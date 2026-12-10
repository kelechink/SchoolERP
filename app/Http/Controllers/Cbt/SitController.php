<?php

namespace App\Http\Controllers\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Student;
use App\Services\Cbt\CbtEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * The student's side, on a school computer or phone: sign in with the
 * admission number and the PIN from the slip, answer, submit.
 */
class SitController extends Controller
{
    public function __construct(private CbtEngine $engine) {}

    private function attempt(Request $request): CbtAttempt
    {
        $attempt = CbtAttempt::with('test.subject', 'student')->find($request->session()->get('cbt_attempt'));
        abort_if($attempt === null, 403, 'Sign in with your admission number and PIN.');

        return $attempt;
    }

    public function login(): View
    {
        return view('cbt.sit-login');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $data = $request->validate(['admission_no' => ['required', 'string', 'max:30'], 'pin' => ['required', 'string', 'max:8']]);

        // The student's own practice PIN opens their weekly practice.
        $student = Student::where('admission_no', trim($data['admission_no']))->where('status', 'active')->first();
        if ($student && $student->practice_pin && hash_equals($student->practice_pin, trim($data['pin']))) {
            $request->session()->regenerate();
            $request->session()->forget('cbt_attempt');
            $request->session()->put('cbt_student', $student->id);

            return redirect()->route('cbt.sit.practice');
        }

        try {
            $attempt = $this->engine->signIn($data['admission_no'], $data['pin']);
        } catch (RuntimeException $e) {
            return back()->withInput($request->only('admission_no'))->withErrors(['pin' => $e->getMessage()]);
        }
        $request->session()->regenerate();
        $request->session()->forget('cbt_student');
        $request->session()->put('cbt_attempt', $attempt->id);

        return redirect()->route('cbt.sit.exam');
    }

    private function practiceStudent(Request $request): Student
    {
        $student = Student::find($request->session()->get('cbt_student'));
        abort_if($student === null || $student->status !== 'active', 403, 'Sign in with your admission number and practice PIN.');

        return $student;
    }

    /** The student's weekly practice: open quizzes and past scores. */
    public function practice(Request $request): View
    {
        $student = $this->practiceStudent($request);
        $armId = $student->currentEnrollment?->class_arm_id;
        $tests = CbtTest::practice()->with('subject')->where('status', 'published')
            ->where('school_class_id', $student->currentEnrollment?->classArm?->school_class_id)
            ->latest('opens_at')->take(30)->get()
            ->filter(fn (CbtTest $t) => in_array($armId, $t->arm_ids ?? [], true));

        // Students who joined after a quiz was published still get a seat.
        $attempts = CbtAttempt::where('student_id', $student->id)->whereIn('cbt_test_id', $tests->pluck('id'))->get()->keyBy('cbt_test_id');
        foreach ($tests as $test) {
            if (! $attempts->has($test->id) && $test->isOpen()) {
                $attempts[$test->id] = $test->attempts()->create(['student_id' => $student->id, 'pin' => (string) random_int(100000, 999999)]);
            }
        }
        $done = $attempts->whereNotNull('submitted_at');

        return view('cbt.sit-practice', [
            'student' => $student, 'tests' => $tests, 'attempts' => $attempts,
            'average' => $done->isEmpty() ? null : (int) round($done->avg('percent')),
            'streak' => $this->streak($tests, $attempts),
        ]);
    }

    /** Weeks in a row with at least one practice quiz finished, counting back from the latest. */
    private function streak($tests, $attempts): int
    {
        $weeks = $tests->groupBy(fn ($t) => $t->week_starting?->toDateString())->sortKeysDesc();
        $streak = 0;
        foreach ($weeks as $weekTests) {
            if ($weekTests->contains(fn ($t) => $attempts->get($t->id)?->submitted_at)) {
                $streak++;
            } elseif ($weekTests->contains(fn ($t) => $t->isOpen())) {
                continue; // this week is still open
            } else {
                break;
            }
        }

        return $streak;
    }

    public function openPractice(Request $request, CbtAttempt $attempt): RedirectResponse
    {
        $student = $this->practiceStudent($request);
        abort_unless($attempt->student_id === $student->id && $attempt->test->isPractice(), 404);
        if (! $attempt->submitted_at && ! $attempt->test->isOpen()) {
            return back()->with('error', 'This practice quiz has closed.');
        }
        $request->session()->put('cbt_attempt', $attempt->id);

        return redirect()->route($attempt->submitted_at ? 'cbt.sit.done' : 'cbt.sit.exam');
    }

    public function exam(Request $request): View|RedirectResponse
    {
        $attempt = $this->attempt($request);
        if ($attempt->isOverdue()) {
            $this->engine->submit($attempt);
        }
        if ($attempt->submitted_at) {
            return redirect()->route('cbt.sit.done');
        }
        if (! $attempt->started_at) {
            return view('cbt.sit-ready', ['attempt' => $attempt]);
        }
        $questions = CbtQuestion::whereIn('id', $attempt->question_order)->get()->keyBy('id');
        $items = collect($attempt->question_order)->map(function ($id) use ($questions, $attempt) {
            $q = $questions[$id];
            $order = $attempt->option_orders[$id];
            $given = $attempt->answers[$id] ?? null;

            return ['id' => $id, 'body' => $q->body, 'options' => array_map(fn ($i) => $q->options[$i], $order),
                'chosen' => $given === null ? null : array_search((int) $given, $order, true)];
        });

        return view('cbt.sit-exam', ['attempt' => $attempt, 'items' => $items, 'secondsLeft' => max(0, now()->diffInSeconds($attempt->ends_at, false))]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->engine->start($this->attempt($request), $request->ip());

        return redirect()->route('cbt.sit.exam');
    }

    public function answer(Request $request): JsonResponse
    {
        $attempt = $this->attempt($request);
        $data = $request->validate(['question' => ['required', 'integer'], 'choice' => ['nullable', 'integer', 'min:0', 'max:4']]);
        try {
            $this->engine->answer($attempt, (int) $data['question'], isset($data['choice']) ? (int) $data['choice'] : null);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'submitted' => (bool) $attempt->fresh()->submitted_at], 409);
        }

        return response()->json(['ok' => true, 'answered' => count($attempt->answers ?? [])]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $this->engine->submit($this->attempt($request));

        return redirect()->route('cbt.sit.done');
    }

    public function done(Request $request): View
    {
        $attempt = $this->attempt($request);
        abort_unless($attempt->submitted_at, 404);
        $review = null;
        if ($attempt->test->isPractice()) {
            // Practice is for learning: show every question with the right answer and why.
            $questions = CbtQuestion::whereIn('id', $attempt->question_order ?? [])->get()->keyBy('id');
            $review = collect($attempt->question_order ?? [])->filter(fn ($id) => $questions->has($id))->map(fn ($id) => [
                'question' => $questions[$id],
                'given' => isset($attempt->answers[$id]) ? (int) $attempt->answers[$id] : null,
            ]);
        }

        return view('cbt.sit-done', ['attempt' => $attempt, 'review' => $review, 'practice' => $request->session()->has('cbt_student')]);
    }

    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget('cbt_attempt');
        if ($request->session()->has('cbt_student') && $request->boolean('back')) {
            return redirect()->route('cbt.sit.practice');
        }
        $request->session()->forget('cbt_student');

        return redirect()->route('cbt.sit.login');
    }
}
