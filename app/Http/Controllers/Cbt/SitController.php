<?php

namespace App\Http\Controllers\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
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
        try {
            $attempt = $this->engine->signIn($data['admission_no'], $data['pin']);
        } catch (RuntimeException $e) {
            return back()->withInput($request->only('admission_no'))->withErrors(['pin' => $e->getMessage()]);
        }
        $request->session()->regenerate();
        $request->session()->put('cbt_attempt', $attempt->id);

        return redirect()->route('cbt.sit.exam');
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

        return view('cbt.sit-done', ['attempt' => $attempt]);
    }

    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget('cbt_attempt');

        return redirect()->route('cbt.sit.login');
    }
}
