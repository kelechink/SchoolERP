<?php

namespace App\Services\Insights;

use App\Models\ClassArm;
use App\Models\ResultComment;
use App\Models\ResultSummary;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Models\TraitRating;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\Pseudonyms;
use App\Services\Results\CommentSuggester;
use Illuminate\Support\Collection;

/**
 * Drafts report card comments for a whole class in one model call, from each
 * child's results, strongest and weakest subjects, behaviour ratings and
 * attendance. Drafts are saved apart from the real comment: they count only
 * when a teacher (or the principal) reviews and saves them.
 */
class CommentDrafter
{
    public function __construct(private AssistantModel $model, private CommentSuggester $rules) {}

    /**
     * @param  'class_teacher'|'principal'  $role
     * @return array{drafted: int, by: string}
     */
    public function draft(Term $term, ClassArm $arm, string $role): array
    {
        $summaries = ResultSummary::with('student')->where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->get();
        if ($summaries->isEmpty()) {
            return ['drafted' => 0, 'by' => 'none'];
        }
        $ids = $summaries->pluck('student_id');
        $results = SubjectResult::with('subject')->where('term_id', $term->id)->whereIn('student_id', $ids)->get()->groupBy('student_id');
        $traits = TraitRating::where('term_id', $term->id)->whereIn('student_id', $ids)->get()->groupBy('student_id');
        $comments = ResultComment::where('term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id');

        $profiles = $summaries->mapWithKeys(fn (ResultSummary $s) => [$s->student->ulid => $this->profile($s, $results->get($s->student_id, collect()), $traits->get($s->student_id, collect()), $comments->get($s->student_id))]);

        [$drafts, $by] = $this->ask($profiles, $role, $arm);

        foreach ($summaries as $s) {
            $text = $drafts[$s->student->ulid] ?? $this->fallback($role, $profiles[$s->student->ulid]);
            ResultComment::updateOrCreate(['student_id' => $s->student_id, 'term_id' => $term->id], [$role.'_draft' => mb_substr(trim($text), 0, 500)]);
        }

        activity()->event('drafted')->withProperties(['arm' => $arm->label(), 'role' => $role, 'by' => $by])->log('AI comment drafts for '.$arm->label());

        return ['drafted' => $summaries->count(), 'by' => $by];
    }

    private function profile(ResultSummary $s, Collection $results, Collection $traits, ?ResultComment $comment): array
    {
        $sorted = $results->sortByDesc('total');

        return [
            'first_name' => $s->student->first_name,
            'gender' => $s->student->gender,
            'average' => (float) $s->average,
            'position' => $s->position ? "{$s->position} of {$s->out_of}" : null,
            'best' => $sorted->take(2)->map(fn ($r) => $r->subject->name.' ('.(float) $r->total.')')->values()->all(),
            'weakest' => $sorted->reverse()->take(2)->filter(fn ($r) => $r->total < 60)->map(fn ($r) => $r->subject->name.' ('.(float) $r->total.')')->values()->all(),
            'behaviour' => $traits->sortByDesc('rating')->map(fn ($t) => "{$t->trait} {$t->rating}/5")->take(4)->values()->all(),
            'days_absent' => $comment?->days_absent,
        ];
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function ask(Collection $profiles, string $role, ClassArm $arm): array
    {
        $who = $role === 'principal' ? 'the principal (one short sentence, formal and encouraging)' : 'the class teacher (two sentences, personal and specific)';
        $instructions = <<<TXT
You draft end-of-term report card comments for a Nigerian school, written by {$who}.
- Plain British English. Mention a real strength and one clear area to improve, using the subjects given.
- Be kind and honest: never insult or label a child, never mention other children, never invent facts.
- Use the child's name (first_name) and the right pronoun for the gender given.
- Return only a JSON object mapping each key to its comment, with no other text. Each comment is at most 300 characters.
TXT;

        // Real names stay here; the model sees "Pupil 1", "Pupil 2"…
        $pseudonyms = new Pseudonyms;
        $masked = $profiles->map(fn ($p) => ['first_name' => $pseudonyms->for($p['first_name'])] + $p);

        try {
            $text = $this->model->write($instructions."\n- ".Pseudonyms::INSTRUCTION, 'Class: '.$arm->label()."\n".json_encode($masked, JSON_PRETTY_PRINT));
            if ($text && preg_match('/\{.*\}/s', $text, $m)) {
                $parsed = json_decode($m[0], true);
                if (is_array($parsed)) {
                    return [collect($parsed)->only($profiles->keys())->filter(fn ($v) => is_string($v) && trim($v) !== '')->map(fn ($v) => $pseudonyms->restore($v))->all(), mb_substr($this->model->name(), 0, 20)];
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return [[], 'rules'];
    }

    /** A specific rule-based comment when no model is available. */
    private function fallback(string $role, array $p): string
    {
        if ($role === 'principal') {
            return $this->rules->principal($p['average']);
        }
        $text = $this->rules->classTeacher($p['first_name'], $p['average']);
        if ($p['best']) {
            $text .= ' Strongest in '.preg_replace('/ \(.*\)$/', '', $p['best'][0]).'.';
        }
        if ($p['weakest']) {
            $text .= ' More practice needed in '.preg_replace('/ \(.*\)$/', '', $p['weakest'][0]).'.';
        }

        return $text;
    }
}
