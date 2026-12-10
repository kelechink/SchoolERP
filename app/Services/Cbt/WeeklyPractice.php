<?php

namespace App\Services\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\ClassArm;
use App\Models\LessonNote;
use App\Models\Term;
use App\Models\User;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Weekly practice: each approved lesson note becomes a short practice quiz.
 * The AI drafts the questions from what was actually taught that week,
 * checking facts on the web when the school allows it. Questions the class
 * got wrong in earlier practice come back as revision. Students sit it with
 * their own practice PIN, marking is automatic, and parents get a summary.
 */
class WeeklyPractice
{
    private const INSTRUCTIONS = <<<'TXT'
You write weekly practice questions for students at a Nigerian school, from the lesson note their teacher taught this week.

Rules:
- Test only what the lesson note covers, at the level of the class named. Use the Nigerian (NERDC) curriculum for that level as your guide to depth and wording.
- If you can search the web, check any facts, figures, dates and definitions you use against reliable educational sources, and list the pages you relied on.
- Multiple choice: exactly four options, one correct. Wrong options should be plausible mistakes a student at this level would make, not jokes.
- Mix difficulty: about a third easy (recall), a third medium (apply), a third hard (reason or multi-step).
- Keep each question self-contained and under 60 words. Use Nigerian names, naira and local examples where natural.
- For each question write a one or two sentence explanation a student can learn from: why the right answer is right.
- Never include anything unsuitable for children.

Reply with JSON only, no other text, in this shape:
{"questions":[{"question":"...","options":["...","...","...","..."],"answer":0,"explanation":"...","difficulty":"easy"}],"sources":["https://..."]}
"answer" is the index (0 to 3) of the correct option.
TXT;

    public function __construct(
        private AssistantModel $model,
        private CbtEngine $engine,
        private Messenger $messenger,
        private CurrentSchool $current,
    ) {}

    private function settings(): array
    {
        return (array) $this->current->get()->setting('practice');
    }

    /** Draft (and, if the school allows, publish) the practice quiz for one lesson note. */
    public function forNote(LessonNote $note, ?User $by = null): CbtTest
    {
        if ($note->status !== 'approved') {
            throw new RuntimeException('Only approved lesson notes become practice quizzes.');
        }
        if ($existing = CbtTest::practice()->where('lesson_note_id', $note->id)->first()) {
            return $existing;
        }
        $term = Term::current() ?? throw new RuntimeException('Set the current term first.');
        $settings = $this->settings();
        $count = max(3, min(20, (int) ($settings['questions'] ?? 10)));

        $drafted = $this->draft($note, $count, (bool) ($settings['research'] ?? true));
        $revision = $this->revisionQuestions($note, 3);

        $test = DB::transaction(function () use ($note, $term, $drafted, $revision, $settings, $by) {
            $ids = [];
            foreach ($drafted['questions'] as $q) {
                $ids[] = CbtQuestion::create([
                    'subject_id' => $note->subject_id, 'school_class_id' => $note->school_class_id,
                    'topic' => Str::limit($note->topic, 97), 'body' => $q['question'], 'options' => $q['options'],
                    'answer' => $q['answer'], 'explanation' => $q['explanation'], 'difficulty' => $q['difficulty'],
                    'source' => 'ai', 'lesson_note_id' => $note->id, 'created_by' => $by?->id,
                ])->id;
            }
            $ids = array_merge($ids, $revision->all());
            $tz = config('figureedu.timezone');
            $weekStart = CarbonImmutable::parse($note->week_starting, $tz)->startOfWeek();

            return CbtTest::create([
                'term_id' => $term->id, 'subject_id' => $note->subject_id, 'school_class_id' => $note->school_class_id,
                'arm_ids' => ClassArm::where('school_class_id', $note->school_class_id)->pluck('id')->all(),
                'title' => Str::limit('Practice: '.$note->topic, 117), 'kind' => 'practice', 'lesson_note_id' => $note->id,
                'week_starting' => $weekStart->toDateString(),
                'instructions' => 'Practice on this week\'s lesson. It does not count towards your results. After you submit, you will see the right answers and why.'
                    .($revision->isNotEmpty() ? ' It includes '.$revision->count().' revision question(s) from earlier weeks.' : ''),
                'sources' => implode("\n", $drafted['sources']) ?: null,
                'duration_minutes' => max(5, (int) ($settings['duration_minutes'] ?? 20)),
                'opens_at' => now(), 'closes_at' => $weekStart->addWeeks(1)->endOfWeek()->utc(),
                'question_ids' => $ids, 'question_count' => count($ids), 'shuffle' => true, 'show_score' => true,
                'status' => 'draft', 'created_by' => $by?->id,
            ]);
        });

        if ($settings['auto_publish'] ?? false) {
            $this->publish($test);
        } else {
            $this->tellTeacher($test, $note);
        }

        return $test;
    }

    /**
     * Every approved lesson note for the week without a practice quiz yet.
     *
     * @return array{made: int, errors: list<string>}
     */
    public function runWeek(CarbonImmutable $weekStart): array
    {
        $made = 0;
        $errors = [];
        if (! ($this->settings()['enabled'] ?? true)) {
            return compact('made', 'errors');
        }
        $notes = LessonNote::with(['subject', 'schoolClass'])->where('status', 'approved')
            ->whereBetween('week_starting', [$weekStart->toDateString(), $weekStart->endOfWeek()->toDateString()])
            ->whereNotIn('id', CbtTest::practice()->whereNotNull('lesson_note_id')->pluck('lesson_note_id'))
            ->get();
        foreach ($notes as $note) {
            try {
                $this->forNote($note);
                $made++;
            } catch (Throwable $e) {
                $errors[] = "{$note->schoolClass->name} {$note->subject->name} ({$note->topic}): {$e->getMessage()}";
            }
        }

        return compact('made', 'errors');
    }

    public function publish(CbtTest $test): int
    {
        if (! $test->isPractice()) {
            throw new RuntimeException('Not a practice quiz.');
        }
        if ($test->closes_at->isPast()) {
            $test->update(['closes_at' => now()->addWeek()]);
        }
        $test->update(['question_count' => count($test->question_ids)]);

        return $this->engine->publish($test->fresh());
    }

    /**
     * Ask the model for questions and keep only well-formed ones.
     *
     * @return array{questions: list<array>, sources: list<string>}
     */
    public function draft(LessonNote $note, int $count, bool $research = true): array
    {
        $note->loadMissing(['schoolClass', 'subject']);
        $class = $note->schoolClass;
        $stage = $class->standard_key && $class->standard_key !== $class->name ? " (equivalent to {$class->standard_key})" : '';
        $material = "Class: {$class->name}{$stage}\nSubject: {$note->subject->name}\nWeek starting: {$note->week_starting->format('j F Y')}\n"
            ."Topic: {$note->topic}\n"
            .($note->objectives ? "Objectives:\n".Str::limit($note->objectives, 1500)."\n" : '')
            ."Lesson note:\n".Str::limit($note->content, 8000)."\n\n"
            ."Write {$count} questions.";

        $reply = $research ? $this->model->research(self::INSTRUCTIONS, $material) : null;
        $reply ??= $this->model->write(self::INSTRUCTIONS, $material);
        if ($reply === null) {
            throw new RuntimeException($this->model->name() === 'offline'
                ? 'The AI is not set up on this server (no API key), so practice questions cannot be drafted.'
                : 'The AI did not return questions. Try again later.');
        }

        $parsed = $this->parse($reply);
        if (count($parsed['questions']) < 3) {
            throw new RuntimeException('The AI\'s questions were not usable. Try again, or add more detail to the lesson note.');
        }
        $parsed['questions'] = array_slice($parsed['questions'], 0, $count);

        return $parsed;
    }

    /** @return array{questions: list<array>, sources: list<string>} */
    public function parse(string $reply): array
    {
        $start = strpos($reply, '{');
        $end = strrpos($reply, '}');
        $data = $start === false || $end === false ? null : json_decode(substr($reply, $start, $end - $start + 1), true);
        $questions = [];
        $seen = [];
        foreach ((array) ($data['questions'] ?? []) as $q) {
            $body = trim((string) ($q['question'] ?? ''));
            $options = array_values(array_map(fn ($o) => trim((string) $o), (array) ($q['options'] ?? [])));
            $answer = $q['answer'] ?? null;
            if ($body === '' || mb_strlen($body) > 1000 || count($options) !== 4 || in_array('', $options, true)
                || count(array_unique(array_map('mb_strtolower', $options))) !== 4 || max(array_map('mb_strlen', $options)) > 200
                || ! is_int($answer) || $answer < 0 || $answer > 3 || isset($seen[mb_strtolower($body)])) {
                continue;
            }
            $seen[mb_strtolower($body)] = true;
            $difficulty = in_array($q['difficulty'] ?? null, ['easy', 'medium', 'hard'], true) ? $q['difficulty'] : 'medium';
            $questions[] = ['question' => $body, 'options' => $options, 'answer' => $answer,
                'explanation' => Str::limit(trim((string) ($q['explanation'] ?? '')), 1000) ?: null, 'difficulty' => $difficulty];
        }
        $sources = collect((array) ($data['sources'] ?? []))->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => Str::startsWith($s, ['http://', 'https://']) && mb_strlen($s) <= 300)->unique()->take(10)->values()->all();

        return ['questions' => $questions, 'sources' => $sources];
    }

    /** Questions from earlier practice in this class and subject that most students got wrong. */
    public function revisionQuestions(LessonNote $note, int $limit): Collection
    {
        $earlier = CbtTest::practice()->where('school_class_id', $note->school_class_id)->where('subject_id', $note->subject_id)
            ->where('status', '!=', 'draft')->latest('id')->take(4)->get();
        $stats = [];
        foreach ($earlier as $test) {
            foreach ($test->attempts()->whereNotNull('submitted_at')->get(['question_order', 'answers']) as $a) {
                foreach ($a->question_order ?? [] as $qid) {
                    $stats[$qid]['seen'] = ($stats[$qid]['seen'] ?? 0) + 1;
                    $stats[$qid]['given'][] = $a->answers[$qid] ?? null;
                }
            }
        }
        if ($stats === []) {
            return collect();
        }
        $keys = CbtQuestion::whereIn('id', array_keys($stats))->pluck('answer', 'id');

        return collect($stats)->map(function ($s, $qid) use ($keys) {
            $right = collect($s['given'])->filter(fn ($g) => $g !== null && (int) $g === (int) ($keys[$qid] ?? -1))->count();

            return ['id' => $qid, 'seen' => $s['seen'], 'rate' => $right / $s['seen']];
        })->filter(fn ($r) => $r['seen'] >= 3 && $r['rate'] < 0.5 && $keys->has($r['id']))
            ->sortBy('rate')->take($limit)->pluck('id')->values();
    }

    private function tellTeacher(CbtTest $test, LessonNote $note): void
    {
        $phone = $note->staff?->phone ?: $note->staff?->user?->phone;
        if (! $phone) {
            return;
        }
        $this->messenger->send($phone, Templates::render('practice_ready', [
            'name' => $note->staff->first_name, 'topic' => $note->topic,
            'class' => $test->schoolClass->name, 'count' => count($test->question_ids),
            'link' => route('cbt.show', $test),
        ]), 'practice', ['cbt_test_id' => $test->id]);
    }

    /**
     * One message per family: each child's practice scores for the week,
     * with the topics to go over again.
     *
     * @return int families messaged
     */
    public function reportWeek(CarbonImmutable $weekStart): int
    {
        $tests = CbtTest::practice()->with(['subject'])->where('status', '!=', 'draft')
            ->whereDate('week_starting', $weekStart->toDateString())->whereNull('reported_at')->get();
        if ($tests->isEmpty()) {
            return 0;
        }
        $attempts = CbtAttempt::with('student')->whereIn('cbt_test_id', $tests->pluck('id'))->get()->groupBy('student_id');
        $sent = 0;
        foreach ($attempts as $rows) {
            $student = $rows->first()->student;
            if ($student->status !== 'active') {
                continue;
            }
            $lines = $rows->map(function (CbtAttempt $a) use ($tests) {
                $test = $tests->firstWhere('id', $a->cbt_test_id);
                $topic = Str::after($test->title, 'Practice: ');

                return $a->submitted_at
                    ? "{$test->subject->name} ({$topic}): {$a->correct}/{$a->total}".($a->percent < 50 ? ' — worth revising' : '')
                    : "{$test->subject->name} ({$topic}): not attempted";
            })->implode("\n");
            $done = $rows->whereNotNull('submitted_at');
            $average = $done->isEmpty() ? null : (int) round($done->avg('percent'));
            $sent += $this->messenger->toGuardians($student, Templates::render('practice_report', [
                'student' => $student->first_name, 'lines' => $lines,
                'summary' => $average === null ? 'No practice was done this week.' : "Average: {$average}%.",
                'pin' => $student->practicePin(), 'link' => route('cbt.sit.login'),
            ]), 'practice_report', ['student_id' => $student->id]) > 0 ? 1 : 0;
        }
        $tests->each->update(['reported_at' => now()]);

        return $sent;
    }
}
