<?php

namespace App\Http\Controllers\Study;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudyChat;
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

        return view('study.student', [
            'student' => $student,
            'chats' => $chats,
            'chat' => $current?->load('messages'),
            'unavailable' => $this->helper->unavailable($student),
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
        $this->helper->ask($current, $student, $data['message']);

        return redirect()->route('cbt.sit.study.chat', $current->ulid)->withFragment('latest');
    }
}
