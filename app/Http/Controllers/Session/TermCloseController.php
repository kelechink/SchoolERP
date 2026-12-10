<?php

namespace App\Http\Controllers\Session;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\Term;
use App\Services\Session\Promoter;
use App\Services\Session\TermCloser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Term close checklist, session promotion and starting the next session. */
class TermCloseController extends Controller
{
    private function nextSession(AcademicSession $session): ?AcademicSession
    {
        return AcademicSession::where('starts_on', '>', $session->starts_on)->orderBy('starts_on')->first();
    }

    public function index(TermCloser $closer, Promoter $promoter): View
    {
        $term = Term::current()?->load('academicSession');
        abort_unless($term, 404, 'Set up a session first.');
        $session = $term->academicSession;
        $next = $this->nextSession($session);

        return view('session.close', [
            'term' => $term,
            'check' => $term->isClosed() ? null : $closer->checklist($term),
            'following' => $term->following()?->load('academicSession'),
            'isLastTerm' => $term->number === (int) $session->terms()->max('number'),
            'nextSession' => $next,
            'promotionReady' => $promoter->ready($session),
            'promoted' => Promotion::where('from_session_id', $session->id)->count(),
            'toPromote' => Enrollment::where(['academic_session_id' => $session->id, 'status' => 'active'])->whereHas('student', fn ($q) => $q->where('status', 'active'))->count(),
        ]);
    }

    public function close(Request $request, TermCloser $closer): RedirectResponse
    {
        $data = $request->validate(['force' => ['boolean'], 'reason' => ['nullable', 'string', 'max:255']]);
        $term = Term::current();
        try {
            $now = $closer->close($term, $request->user(), (bool) ($data['force'] ?? false), $data['reason'] ?? null);
        } catch (HttpException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $term->name.' is closed.'.($now ? ' '.$now->label().' is now the current term.' : ' Promote students, then start the next session.'));
    }

    public function promotion(Request $request, Promoter $promoter): View|RedirectResponse
    {
        $session = AcademicSession::current();
        $next = $session ? $this->nextSession($session) : null;
        if (! $next) {
            return redirect()->route('session.index')->with('error', 'Add next session first (Setup, Sessions and terms).');
        }
        $arm = $request->filled('arm') ? ClassArm::where('ulid', $request->string('arm'))->firstOrFail() : null;

        return view('session.promotion', [
            'session' => $session, 'next' => $next, 'arm' => $arm, 'ready' => $promoter->ready($session),
            'passMark' => $promoter->passMark(),
            'arms' => ClassArm::with('schoolClass')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name]),
            'rows' => $arm ? $promoter->proposals($session, $next, $arm) : collect(),
            'summary' => $promoter->proposals($session, $next)->groupBy(fn ($r) => $r['done'] ? 'done' : $r['decision'])->map->count(),
        ]);
    }

    public function promote(Request $request, Promoter $promoter): RedirectResponse
    {
        $data = $request->validate(['arm' => ['nullable', 'string'], 'decisions' => ['array'], 'decisions.*' => ['in:'.implode(',', array_keys(Promotion::DECISIONS))]]);
        $session = AcademicSession::current();
        $next = $this->nextSession($session);
        abort_unless($next, 422);
        $arm = filled($data['arm'] ?? null) ? ClassArm::where('ulid', $data['arm'])->firstOrFail() : null;
        $ids = Student::whereIn('ulid', array_keys($data['decisions'] ?? []))->pluck('id', 'ulid');
        $overrides = collect($data['decisions'] ?? [])->mapWithKeys(fn ($d, $ulid) => isset($ids[$ulid]) ? [$ids[$ulid] => $d] : [])->all();

        try {
            $counts = $promoter->apply($session, $next, $request->user(), $overrides, $arm);
        } catch (HttpException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', collect($counts)->filter()->map(fn ($n, $d) => $n.' '.strtolower(Promotion::DECISIONS[$d]))->join(', ') ?: 'Nothing left to promote here.');
    }

    public function startSession(Request $request, Promoter $promoter): RedirectResponse
    {
        $session = AcademicSession::current();
        $next = $this->nextSession($session);
        abort_unless($next && $promoter->ready($session), 422);
        $left = Enrollment::where(['academic_session_id' => $session->id, 'status' => 'active'])->whereHas('student', fn ($q) => $q->where('status', 'active'))->count();
        if ($left > 0) {
            return back()->with('error', "{$left} students still need a promotion decision.");
        }
        $first = $next->terms()->orderBy('number')->firstOrFail();
        $first->makeCurrent();
        activity()->causedBy($request->user())->event('session_started')->log('Started '.$next->name);

        return redirect()->route('session.index')->with('status', $first->label().' is now the current term. Generate invoices for the new term from Fees.');
    }
}
