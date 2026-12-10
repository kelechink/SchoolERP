<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudyChat;
use App\Models\StudyConsent;
use App\Services\Study\StudyConsents;
use App\Services\Study\StudyHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A parent reads the consent form, turns the study helper on or off for their child, and can read the chats. */
class StudyConsentController extends Controller
{
    private function guardianFor(Request $request, Student $student): Guardian
    {
        return $student->guardians()->where('user_id', $request->user()->id)->firstOrFail();
    }

    public function form(Request $request, Student $student, StudyHelper $helper, StudyConsents $consents): View
    {
        $this->guardianFor($request, $student);
        abort_unless($helper->settings()['enabled'], 404);

        return view('portal.study-consent', [
            'student' => $student,
            'terms' => $consents->terms($student, $helper->settings()),
            'consented' => $consents->has($student),
            'needsRenewal' => $student->study_consent_at && ! $consents->has($student),
            'history' => StudyConsent::with('guardian')->where('student_id', $student->id)->latest('id')->take(10)->get(),
            'version' => StudyConsents::FORM_VERSION,
        ]);
    }

    public function update(Request $request, Student $student, StudyConsents $consents): RedirectResponse
    {
        $guardian = $this->guardianFor($request, $student);
        $on = $request->boolean('consent');
        if ($on) {
            $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to confirm you have read the form and agree.']);
        }
        $consents->record($student, $guardian, $request->user(), $on, $request);
        activity()->causedBy($request->user())->performedOn($student)->event($on ? 'study_consent_given' : 'study_consent_withdrawn')
            ->withProperties(['guardian' => $guardian->name])->log($on ? 'Parent turned on the study helper' : 'Parent turned off the study helper');

        return redirect()->route('portal.study.consent.form', $student)->with('status', $on ? "The study helper is on for {$student->first_name}." : "The study helper is off for {$student->first_name}.");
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
