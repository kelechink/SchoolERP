<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeItem;
use App\Models\UnansweredQuestion;
use App\Services\Assistant\KnowledgeBase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * How the assistant learns the school: items staff write, documents they
 * upload, items the system keeps current, and the weekly list of questions
 * it could not answer (one click turns a staff answer into a new item).
 */
class KnowledgeController extends Controller
{
    public function index(Request $request, KnowledgeBase $knowledge): View
    {
        if ($request->boolean('refresh')) {
            $knowledge->syncSystemItems();
        }

        return view('assistant.knowledge', [
            'items' => KnowledgeItem::with('owner')->orderBy('category')->orderBy('title')->get(),
            'documents' => KnowledgeDocument::with('owner')->latest()->get(),
            'gaps' => UnansweredQuestion::where('status', 'open')->where('created_at', '>=', now()->subDays(7))->latest()->get(),
            'olderGaps' => UnansweredQuestion::where('status', 'open')->where('created_at', '<', now()->subDays(7))->count(),
            'edit' => $request->query('edit') ? KnowledgeItem::where('ulid', $request->query('edit'))->first() : null,
            'fromGap' => $request->query('gap') ? UnansweredQuestion::find($request->query('gap')) : null,
        ]);
    }

    private function rules(): array
    {
        return [
            'category' => ['required', Rule::in(array_keys(KnowledgeItem::CATEGORIES))],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'status' => ['required', 'in:draft,published'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function store(Request $request, KnowledgeBase $knowledge): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['gap_id' => ['nullable', 'integer']]);
        $item = KnowledgeItem::create(collect($data)->except('gap_id')->all() + ['owner_id' => $request->user()->id, 'reviewed_on' => today(), 'source' => $request->filled('gap_id') ? 'gap' : 'manual']);
        $knowledge->indexItem($item);
        if ($request->filled('gap_id') && ($gap = UnansweredQuestion::find($request->integer('gap_id')))) {
            $gap->update(['status' => 'answered', 'knowledge_item_id' => $item->id]);
        }

        return redirect()->route('assistant.knowledge')->with('status', 'Saved'.($item->status === 'published' ? ' and in use by the assistant.' : ' as a draft (not used until published).'));
    }

    public function update(Request $request, KnowledgeItem $knowledgeItem, KnowledgeBase $knowledge): RedirectResponse
    {
        $item = $knowledgeItem;
        abort_if($item->source === 'system', 403, 'This item is kept up to date by the system.');
        $item->update($request->validate($this->rules()) + ['reviewed_on' => today()]);
        $knowledge->indexItem($item);

        return redirect()->route('assistant.knowledge')->with('status', 'Updated.');
    }

    public function destroy(KnowledgeItem $knowledgeItem): RedirectResponse
    {
        $item = $knowledgeItem;
        abort_if($item->source === 'system', 403);
        $item->delete();

        return back()->with('status', 'Deleted.');
    }

    public function upload(Request $request, KnowledgeBase $knowledge): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,docx,txt,md'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $document = KnowledgeDocument::create([
            'title' => $data['title'], 'expires_on' => $data['expires_on'] ?? null, 'owner_id' => $request->user()->id, 'reviewed_on' => today(),
            'path' => $request->file('file')->store('schools/'.$request->user()->school_id.'/knowledge', 'local'),
            'original_name' => $request->file('file')->getClientOriginalName(),
        ]);
        try {
            $count = $knowledge->indexDocument($document);
        } catch (\Throwable $e) {
            report($e);
            $count = 0;
        }

        return back()->with('status', $count
            ? "Uploaded and split into {$count} passages. Check it, then publish it for the assistant to use."
            : 'Uploaded, but no text could be read from it (is it a scanned image?).');
    }

    public function publishDocument(Request $request, KnowledgeDocument $document): RedirectResponse
    {
        $document->update(['status' => $request->input('status') === 'draft' ? 'draft' : 'published', 'reviewed_on' => today()]);

        return back()->with('status', $document->status === 'published' ? 'Published: the assistant now uses it.' : 'Unpublished.');
    }

    public function destroyDocument(KnowledgeDocument $document): RedirectResponse
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return back()->with('status', 'Document deleted.');
    }

    public function dismissGap(UnansweredQuestion $gap): RedirectResponse
    {
        $gap->update(['status' => 'dismissed']);

        return back()->with('status', 'Removed from the list.');
    }
}
