<?php

namespace App\Http\Controllers\Study;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudyChat;
use App\Services\Study\StudyConsents;
use App\Services\Study\StudyHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The student's side: signed in with admission number and practice PIN, like weekly practice. */
class StudentStudyController extends Controller
{
    public function __construct(private StudyHelper $helper) {}

    private function student(Request $request): Student
    {
        $student = Student::find($request->session()->get('cbt_student'));
        abort_if($student === null || $student->status !== 'active', 403, 'Sign in with your admission number and practice PIN.');

        return $student;
    }

    public function show(Request $request, ?string $chat = null): View
    {
        $chat && StudyChat::where('ulid', $chat)->firstOrFail(); // another school's chat is simply not found
        $student = $this->student($request);
        $chats = StudyChat::where('student_id', $student->id)->latest('last_message_at')->take(20)->get();
        $current = $chat ? $chats->firstWhere('ulid', $chat) ?? abort(404) : null;

        $unavailable = $this->helper->unavailable($student);
        if ($unavailable === StudyHelper::NEEDS_CONSENT) {
            // Ask the parents straight away (at most once every few days) and tell the child what happens next.
            $consents = app(StudyConsents::class);
            $consents->ask($student);
            $unavailable .= $consents->asked($student)
                ? ' We have sent your parent a message asking them to read and agree to the form. You can start as soon as they do.'
                : ' Ask your parent to open the parent app and agree on your page. The school office can help if they have not got the app.';
        }

        return view('study.student', [
            'student' => $student,
            'chats' => $chats,
            'chat' => $current?->load('messages'),
            'unavailable' => $unavailable,
            'language' => $request->session()->get('study_language', 'en'),
            'left' => max(0, (int) $this->helper->settings()['daily_limit'] - $this->helper->usedToday($student)),
        ]);
    }

    public function ask(Request $request, ?string $chat = null): RedirectResponse
    {
        $chat && StudyChat::where('ulid', $chat)->firstOrFail();
        $student = $this->student($request);
        $data = $request->validate(['message' => ['required', 'string', 'max:600']]);
        if ($reason = $this->helper->unavailable($student)) {
            return back()->with('error', $reason);
        }
        $current = $chat
            ? StudyChat::where('student_id', $student->id)->where('ulid', $chat)->firstOrFail()
            : StudyChat::create(['student_id' => $student->id]);
        $this->helper->ask($current, $student, $data['message'], (string) $request->session()->get('study_language', 'en'));

        return redirect()->route('cbt.sit.study.chat', $current->ulid)->withFragment('latest');
    }

    /** "Report this answer": the pupil says what is wrong with one helper reply. */
    public function report(Request $request, string $chat): RedirectResponse
    {
        StudyChat::where('ulid', $chat)->firstOrFail();
        $student = $this->student($request);
        $current = StudyChat::where('student_id', $student->id)->where('ulid', $chat)->firstOrFail();
        $data = $request->validate([
            'message' => ['required', 'integer'],
            'reason' => ['required', 'in:'.implode(',', array_keys(StudyHelper::REPORT_REASONS))],
            'note' => ['nullable', 'string', 'max:250'],
        ]);
        $message = $current->messages()->where('role', 'helper')->findOrFail($data['message']);
        if ($message->screen !== 'reported' && $message->model !== 'safety') {
            $this->helper->report($message, $student, $data['reason'], $data['note'] ?? null);
        }

        return redirect()->route('cbt.sit.study.chat', $current->ulid)->withFragment('latest')
            ->with('status', 'Thank you. A teacher will look at that answer. Ask your teacher if you still need help with it.');
    }

    /** The pupil picks the language explanations come in (kept for this sign-in). */
    public function language(Request $request): RedirectResponse
    {
        $this->student($request);
        $data = $request->validate(['language' => ['required', 'in:'.implode(',', array_keys(StudyHelper::LANGUAGES))]]);
        $request->session()->put('study_language', $data['language']);

        return back();
    }
}
