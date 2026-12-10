<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudyChat;
use App\Services\Study\StudyHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A parent turns the study helper on or off for their child, and can read the chats. */
class StudyConsentController extends Controller
{
    private function guardianFor(Request $request, Student $student): Guardian
    {
        return $student->guardians()->where('user_id', $request->user()->id)->firstOrFail();
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $guardian = $this->guardianFor($request, $student);
        $on = $request->boolean('consent');
        $student->update(['study_consent_at' => $on ? now() : null, 'study_consent_guardian_id' => $on ? $guardian->id : null]);
        activity()->causedBy($request->user())->performedOn($student)->event($on ? 'study_consent_given' : 'study_consent_withdrawn')
            ->withProperties(['guardian' => $guardian->name])->log($on ? 'Parent turned on the study helper' : 'Parent turned off the study helper');

        return back()->with('status', $on ? "The study helper is on for {$student->first_name}." : "The study helper is off for {$student->first_name}.");
    }

    public function chats(Request $request, Student $student, StudyHelper $helper): View
    {
        $this->guardianFor($request, $student);
        abort_unless($helper->settings()['parents_can_read'], 404);

        return view('portal.study-chats', [
            'student' => $student,
            'chats' => StudyChat::with('messages')->where('student_id', $student->id)->latest('last_message_at')->take(30)->get(),
        ]);
    }
}
