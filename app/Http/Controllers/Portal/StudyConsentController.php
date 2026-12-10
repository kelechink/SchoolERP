<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\SafeguardingFlag;
use App\Models\Student;
use App\Models\StudyChat;
use App\Models\StudyConsent;
use App\Models\StudyMessage;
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
            'chatCount' => StudyChat::where('student_id', $student->id)->count(),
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

    /**
     * A parent's right to have the chats erased. Chats tied to a safeguarding
     * concern that is still open are kept until staff close it; everything else
     * goes now, messages included.
     */
    public function deleteChats(Request $request, Student $student): RedirectResponse
    {
        $guardian = $this->guardianFor($request, $student);

        $openMessages = SafeguardingFlag::where('student_id', $student->id)->where('status', 'open')
            ->whereNotNull('study_message_id')->pluck('study_message_id');
        $held = StudyMessage::whereIn('id', $openMessages)->pluck('study_chat_id')->unique();

        $deleted = 0;
        StudyChat::where('student_id', $student->id)->whereNotIn('id', $held)->get()
            ->each(function (StudyChat $chat) use (&$deleted) {
                $chat->delete();
                $deleted++;
            });

        activity()->causedBy($request->user())->performedOn($student)->event('study_chats_deleted')
            ->withProperties(['guardian' => $guardian->name, 'deleted' => $deleted, 'kept' => $held->count()])
            ->log('Parent deleted study chats');

        $message = $deleted === 1 ? '1 chat deleted.' : "{$deleted} chats deleted.";
        if ($held->isNotEmpty()) {
            $message .= ' '.($held->count() === 1 ? '1 chat is' : $held->count().' chats are').' kept for now because the school is following up a concern; it will be deleted once that is closed.';
        }

        return back()->with('status', $message);
    }
}
