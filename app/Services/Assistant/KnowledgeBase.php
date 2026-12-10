<?php

namespace App\Services\Assistant;

use App\Models\ClassArm;
use App\Models\FeeStructure;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeItem;
use App\Models\Term;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser as PdfParser;

/**
 * The school's knowledge base: items staff write, documents they upload
 * (split into passages) and items filled in from the system. Searches only
 * published, unexpired material: drafts and expired circulars are never used.
 */
class KnowledgeBase
{
    private const PASSAGE_CHARS = 900;

    private const STOPWORDS = ['the', 'and', 'for', 'what', 'when', 'where', 'how', 'does', 'did', 'is', 'are', 'was', 'can', 'you', 'your',
        'our', 'my', 'me', 'please', 'abeg', 'wetin', 'dey', 'school', 'una', 'with', 'this', 'that', 'there', 'have', 'has', 'about', 'tell', 'know', 'which', 'who'];

    public function __construct(private CurrentSchool $current) {}

    /** @return Collection<int, array{source: string, title: string, text: string}> */
    public function search(string $query, int $limit = 4): Collection
    {
        $words = collect(preg_split('/[^\pL\pN]+/u', Str::lower($query)))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true))->unique()->values();
        if ($words->isEmpty()) {
            return collect();
        }

        $base = KnowledgeChunk::query()->with(['item', 'document'])
            ->where(fn ($q) => $q
                ->whereHas('item', fn ($i) => $i->usable())
                ->orWhereHas('document', fn ($d) => $d->where('status', 'published')
                    ->where(fn ($e) => $e->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))));

        if (DB::getDriverName() === 'mysql') {
            $chunks = (clone $base)->whereRaw('MATCH(title, body) AGAINST (? IN NATURAL LANGUAGE MODE)', [$words->implode(' ')])
                ->orderByRaw('MATCH(title, body) AGAINST (? IN NATURAL LANGUAGE MODE) DESC', [$words->implode(' ')])
                ->limit($limit)->get();
        } else {
            $chunks = (clone $base)->where(function ($q) use ($words) {
                foreach ($words as $w) {
                    $q->orWhere('title', 'like', "%{$w}%")->orWhere('body', 'like', "%{$w}%");
                }
            })->limit(200)->get()
                ->map(function ($c) use ($words) {
                    $hay = Str::lower($c->title.' '.$c->body);
                    $c->score = $words->sum(fn ($w) => substr_count($hay, $w) + (str_contains(Str::lower($c->title), $w) ? 3 : 0));

                    return $c;
                })->sortByDesc('score')->take($limit)->values();
        }

        return $chunks->map(fn (KnowledgeChunk $c) => [
            'source' => $c->knowledge_item_id ? 'item:'.$c->item->ulid : 'document:'.$c->document->ulid,
            'title' => $c->title,
            'text' => $c->body,
        ]);
    }

    public function indexItem(KnowledgeItem $item): void
    {
        $item->chunks()->delete();
        foreach ($this->split($item->body) as $i => $passage) {
            $chunk = new KnowledgeChunk(['title' => $item->title.($i ? ' (cont.)' : ''), 'body' => $passage]);
            $chunk->knowledge_item_id = $item->id;
            $chunk->save();
        }
    }

    public function indexDocument(KnowledgeDocument $document): int
    {
        $document->chunks()->delete();
        $passages = $this->split($this->extractText($document));
        foreach ($passages as $i => $passage) {
            $chunk = new KnowledgeChunk(['title' => $document->title.' (part '.($i + 1).')', 'body' => $passage]);
            $chunk->knowledge_document_id = $document->id;
            $chunk->save();
        }
        $document->update(['chunk_count' => count($passages)]);

        return count($passages);
    }

    /** Plain text from a PDF, Word (.docx) or text upload. */
    public function extractText(KnowledgeDocument $document): string
    {
        $path = Storage::disk('local')->path($document->path);
        $ext = Str::lower(pathinfo($document->original_name, PATHINFO_EXTENSION));

        $text = match ($ext) {
            'pdf' => (new PdfParser)->parseFile($path)->getText(),
            'docx' => $this->docxText($path),
            default => (string) file_get_contents($path),
        };

        return trim(preg_replace("/[ \t]+/", ' ', str_replace("\r", '', $text)));
    }

    private function docxText(string $path): string
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return '';
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $xml = str_replace(['</w:p>', '<w:br/>', '<w:tab/>'], ["\n\n", "\n", ' '], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);
    }

    /** @return list<string> passages of about PASSAGE_CHARS, split on paragraph and sentence breaks */
    public function split(string $text): array
    {
        $paragraphs = preg_split("/\n\s*\n/", trim($text)) ?: [];
        $passages = [];
        $current = '';
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim(preg_replace('/\s+/', ' ', $paragraph));
            if ($paragraph === '') {
                continue;
            }
            foreach (mb_strlen($paragraph) > self::PASSAGE_CHARS ? (preg_split('/(?<=[.!?])\s+/', $paragraph) ?: [$paragraph]) : [$paragraph] as $piece) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 1 > self::PASSAGE_CHARS) {
                    $passages[] = $current;
                    $current = '';
                }
                $current = trim($current.($current === '' ? '' : "\n").$piece);
            }
        }
        if ($current !== '') {
            $passages[] = $current;
        }

        return $passages;
    }

    /**
     * Items the system keeps current: term dates, the fee schedule, class
     * teachers and school contacts. Published automatically; staff can add
     * anything else themselves.
     */
    public function syncSystemItems(): void
    {
        $school = $this->current->get();
        $term = Term::current()?->load('academicSession');

        $items = [];
        if ($term) {
            $next = $term->next_term_starts_on ?? $term->following()?->starts_on;
            $items['term_dates'] = ['calendar', 'Term dates', collect([
                "Current term: {$term->label()}.",
                $term->starts_on ? 'This term started on '.$term->starts_on->format('l j F Y').'.' : null,
                $term->ends_on ? 'This term ends (vacation) on '.$term->ends_on->format('l j F Y').'.' : null,
                $next ? 'Next term resumes on '.$next->format('l j F Y').'.' : null,
            ])->filter()->implode("\n")];

            $fees = FeeStructure::with(['feeItem', 'schoolClass'])->where('term_id', $term->id)->get()
                ->groupBy(fn ($f) => $f->schoolClass->name)
                ->map(fn ($rows, $class) => $class.': '.$rows->map(fn ($f) => $f->feeItem->name.' '.Money::format($f->amount_kobo).($f->feeItem->is_optional ? ' (optional)' : ''))->implode(', ')
                    .'. Total compulsory '.Money::format($rows->reject(fn ($f) => $f->feeItem->is_optional)->sum('amount_kobo')).'.');
            if ($fees->isNotEmpty()) {
                $items['fee_schedule'] = ['fees', 'Fee schedule for '.$term->label(), "School fees by class:\n".$fees->implode("\n")
                    ."\nFees can be paid online by card, bank transfer or USSD through the parent pay link."];
            }
        }

        $teachers = ClassArm::with(['schoolClass', 'classTeacher'])->get()->filter(fn ($a) => $a->classTeacher)
            ->map(fn ($a) => $a->label().': '.$a->classTeacher->fullName());
        if ($teachers->isNotEmpty()) {
            $items['class_teachers'] = ['contacts', 'Class teachers', "Class teachers:\n".$teachers->implode("\n")];
        }

        $contact = collect([
            $school->phone ? "Phone: {$school->phone}" : null,
            $school->email ? "Email: {$school->email}" : null,
            $school->address ? "Address: {$school->address}" : null,
            ($hours = $school->setting('school_hours')) ? "School hours: {$hours['start']} to {$hours['end']}, Monday to Friday." : null,
        ])->filter();
        if ($contact->isNotEmpty()) {
            $items['school_contacts'] = ['contacts', 'Contacting '.$school->name, $contact->implode("\n")];
        }

        foreach ($items as $key => [$category, $title, $body]) {
            $item = KnowledgeItem::where('system_key', $key)->first() ?? new KnowledgeItem(['system_key' => $key]);
            if ($item->exists && $item->body === $body && $item->title === $title) {
                continue;
            }
            $item->fill(['category' => $category, 'title' => $title, 'body' => $body, 'status' => 'published', 'source' => 'system', 'reviewed_on' => today()])->save();
            $this->indexItem($item);
        }
    }
}
