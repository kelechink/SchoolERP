<?php

namespace App\Services\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Results\ScoreRecorder;
use App\Services\Results\ScoreRejected;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Computer-based tests: a question bank per subject and class, timed tests
 * with a per-student PIN, auto-marking, and scores sent into a CA column.
 * The server keeps the clock: answers after the deadline are refused and
 * unfinished attempts are submitted automatically.
 */
class CbtEngine
{
    /** Seconds allowed after the deadline for a last answer in flight. */
    public const GRACE_SECONDS = 20;

    public function __construct(private ScoreRecorder $scores) {}

    /** Arms of a class this user may run tests for in a subject. @return Collection<int, ClassArm> */
    public function armsFor(User $user, int $classId, Subject $subject): Collection
    {
        return ClassArm::with('schoolClass')->where('school_class_id', $classId)->get()
            ->filter(fn (ClassArm $arm) => $this->scores->canEnter($user, $arm, $subject))->values();
    }

    /** "classId|subjectId" => "JSS 1 · Mathematics" pairs this user teaches (all pairs for overriders). */
    public function pairs(User $user): Collection
    {
        if ($user->can('results.override')) {
            return SchoolClass::with('subjects')->orderBy('level')->get()
                ->flatMap(fn ($c) => $c->subjects->mapWithKeys(fn ($s) => [$c->id.'|'.$s->id => $c->name.' · '.$s->name]));
        }
        $staffId = Staff::where('user_id', $user->id)->value('id');

        return TeacherAssignment::with(['classArm.schoolClass', 'subject'])->where('staff_id', $staffId ?? 0)->get()
            ->mapWithKeys(fn ($a) => [$a->classArm->school_class_id.'|'.$a->subject_id => $a->classArm->schoolClass->name.' · '.$a->subject->name])
            ->sort();
    }

    /**
     * Questions typed or pasted in a simple layout: a numbered question,
     * then lettered options, the correct one marked with *.
     *
     *   1. What is 2 + 2?
     *   A. 3
     *   B. 4 *
     *
     * @return array{questions: list<array{body: string, options: list<string>, answer: int}>, errors: list<string>}
     */
    public function parse(string $text): array
    {
        $blocks = preg_split('/\n\s*(?=\d+\s*[.)]\s)/', "\n".str_replace("\r", '', trim($text)));
        $questions = [];
        $errors = [];
        foreach (array_filter(array_map('trim', $blocks)) as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
            $body = [];
            $options = [];
            $answer = null;
            foreach ($lines as $i => $line) {
                if (preg_match('/^([A-Ea-e])\s*[.)]\s*(.+)$/u', $line, $m)) {
                    $value = trim($m[2]);
                    if (str_ends_with($value, '*')) {
                        $answer = count($options);
                        $value = rtrim(substr($value, 0, -1));
                    }
                    $options[] = $value;
                } elseif (! $options) {
                    $body[] = $i === 0 ? preg_replace('/^\d+\s*[.)]\s*/', '', $line) : $line;
                }
            }
            $label = mb_strimwidth(implode(' ', $body), 0, 50, '…');
            if (! $body) {
                continue;
            }
            if (count($options) < 2) {
                $errors[] = "\"{$label}\": needs at least two options (A. … B. …).";
            } elseif ($answer === null) {
                $errors[] = "\"{$label}\": mark the correct option with * at the end.";
            } else {
                $questions[] = ['body' => implode("\n", $body), 'options' => array_slice($options, 0, 5), 'answer' => $answer];
            }
        }

        return ['questions' => $questions, 'errors' => $errors];
    }

    /** Publish: every active student in the chosen arms gets an attempt with a PIN. @return int new attempts */
    public function publish(CbtTest $test): int
    {
        if (count($test->question_ids) < $test->question_count) {
            throw new RuntimeException('The test needs '.$test->question_count.' questions but only '.count($test->question_ids).' are chosen.');
        }
        if ($test->closes_at->lte($test->opens_at)) {
            throw new RuntimeException('The closing time must be after the opening time.');
        }

        return DB::transaction(function () use ($test) {
            $students = Enrollment::whereIn('class_arm_id', $test->arm_ids)->where('academic_session_id', $test->term->academic_session_id)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))->pluck('student_id');
            $existing = $test->attempts()->pluck('pin', 'student_id');
            $used = $existing->values()->flip();
            $created = 0;
            foreach ($students as $studentId) {
                if ($existing->has($studentId)) {
                    continue;
                }
                do {
                    $pin = (string) random_int(100000, 999999);
                } while ($used->has($pin));
                $used[$pin] = true;
                $test->attempts()->create(['student_id' => $studentId, 'pin' => $pin]);
                $created++;
            }
            $test->update(['status' => 'published']);

            return $created;
        });
    }

    /** Admission number and PIN → the attempt, if the test is open. */
    public function signIn(string $admissionNo, string $pin): CbtAttempt
    {
        $student = Student::where('admission_no', trim($admissionNo))->first();
        $attempt = $student ? CbtAttempt::with('test')->where('student_id', $student->id)->where('pin', trim($pin))->latest('id')->first() : null;
        if (! $attempt) {
            throw new RuntimeException('Admission number or PIN not recognised. Check your slip.');
        }
        $test = $attempt->test;
        if ($test->status !== 'published' || now()->lt($test->opens_at)) {
            throw new RuntimeException('This test has not opened yet. It opens at '.$test->opens_at->timezone(config('figureedu.timezone'))->format('g:ia, j M').'.');
        }
        if ($attempt->submitted_at) {
            throw new RuntimeException('You have already submitted this test.');
        }
        if (now()->gt($test->closes_at) && ! $attempt->started_at) {
            throw new RuntimeException('This test closed at '.$test->closes_at->timezone(config('figureedu.timezone'))->format('g:ia, j M').'.');
        }

        return $attempt;
    }

    public function start(CbtAttempt $attempt, ?string $ip = null): CbtAttempt
    {
        if ($attempt->started_at) {
            return $attempt;
        }
        $test = $attempt->test;
        $pool = collect($test->question_ids);
        $chosen = $test->shuffle ? $pool->shuffle()->take($test->question_count) : $pool->take($test->question_count);
        $questions = CbtQuestion::whereIn('id', $chosen)->get()->keyBy('id');
        $optionOrders = $chosen->mapWithKeys(fn ($id) => [$id => $test->shuffle ? collect(range(0, count($questions[$id]->options) - 1))->shuffle()->all() : range(0, count($questions[$id]->options) - 1)]);
        $ends = now()->addMinutes($test->duration_minutes + $attempt->extra_minutes);
        $attempt->update([
            'question_order' => $chosen->values()->all(), 'option_orders' => $optionOrders->all(), 'answers' => [],
            'started_at' => now(), 'ends_at' => $ends->min($test->closes_at), 'ip' => $ip,
        ]);

        return $attempt;
    }

    /** Record an answer given as the position the student saw. */
    public function answer(CbtAttempt $attempt, int $questionId, ?int $shownIndex): void
    {
        if ($attempt->submitted_at) {
            throw new RuntimeException('This test has been submitted.');
        }
        if ($attempt->ends_at && now()->gt($attempt->ends_at->copy()->addSeconds(self::GRACE_SECONDS))) {
            $this->submit($attempt);
            throw new RuntimeException('Time is up. Your answers have been submitted.');
        }
        if (! in_array($questionId, $attempt->question_order ?? [], true)) {
            throw new RuntimeException('That question is not in your test.');
        }
        $order = $attempt->option_orders[$questionId] ?? [];
        $answers = $attempt->answers ?? [];
        if ($shownIndex === null) {
            unset($answers[$questionId]);
        } else {
            if (! array_key_exists($shownIndex, $order)) {
                throw new RuntimeException('Choose one of the options.');
            }
            $answers[$questionId] = $order[$shownIndex];
        }
        $attempt->update(['answers' => $answers]);
    }

    public function submit(CbtAttempt $attempt): CbtAttempt
    {
        if ($attempt->submitted_at) {
            return $attempt;
        }
        $ids = $attempt->question_order ?? [];
        $key = CbtQuestion::whereIn('id', $ids)->pluck('answer', 'id');
        $correct = collect($attempt->answers ?? [])->filter(fn ($given, $qid) => isset($key[$qid]) && (int) $key[$qid] === (int) $given)->count();
        $total = count($ids) ?: $attempt->test->question_count;
        $attempt->update(['submitted_at' => now(), 'correct' => $correct, 'total' => $total, 'percent' => $total ? round($correct / $total * 100, 1) : 0,
            'started_at' => $attempt->started_at ?? now()]);

        return $attempt;
    }

    /** Submit every attempt whose time is up. @return int submitted */
    public function finaliseOverdue(): int
    {
        $n = 0;
        CbtAttempt::with('test')->whereNull('submitted_at')->whereNotNull('ends_at')->where('ends_at', '<', now()->subSeconds(self::GRACE_SECONDS))
            ->each(function (CbtAttempt $a) use (&$n) {
                $this->submit($a);
                $n++;
            });

        return $n;
    }

    /** Put each submitted score into the test's CA column, scaled to the column's maximum. @return array{sent: int, errors: list<string>} */
    public function sendToCa(CbtTest $test, User $user): array
    {
        $component = $test->component ?? throw new RuntimeException('Choose which CA column this test fills first.');
        $sent = 0;
        $errors = [];
        foreach ($test->attempts()->with('student')->whereNotNull('submitted_at')->get() as $attempt) {
            $armId = Enrollment::where(['student_id' => $attempt->student_id, 'academic_session_id' => $test->term->academic_session_id])->value('class_arm_id');
            try {
                $this->scores->record($user, $test->term, ClassArm::findOrFail($armId), $test->subject, $attempt->student, $component,
                    round((float) $attempt->percent / 100 * $component->max_score, 1));
                $sent++;
            } catch (ScoreRejected $e) {
                $errors[] = $attempt->student->fullName().': '.$e->getMessage();
            }
        }
        $test->update(['scores_sent_at' => now()]);

        return ['sent' => $sent, 'errors' => $errors];
    }

    /** Per question: how many saw it and what share got it right. */
    public function itemAnalysis(CbtTest $test): Collection
    {
        $attempts = $test->attempts()->whereNotNull('submitted_at')->get(['question_order', 'answers']);
        $questions = CbtQuestion::whereIn('id', $test->question_ids)->get();

        return $questions->map(function (CbtQuestion $q) use ($attempts) {
            $saw = $attempts->filter(fn ($a) => in_array($q->id, $a->question_order ?? [], true));
            $right = $saw->filter(fn ($a) => isset($a->answers[$q->id]) && (int) $a->answers[$q->id] === $q->answer)->count();
            $picks = collect(range(0, count($q->options) - 1))->mapWithKeys(fn ($i) => [$i => $saw->filter(fn ($a) => isset($a->answers[$q->id]) && (int) $a->answers[$q->id] === $i)->count()]);

            return ['question' => $q, 'seen' => $saw->count(), 'percent' => $saw->count() ? (int) round($right / $saw->count() * 100) : null, 'picks' => $picks];
        })->sortBy(fn ($r) => $r['percent'] ?? 101)->values();
    }
}
