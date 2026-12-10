<?php

namespace App\Http\Controllers\Study;

use App\Http\Controllers\Controller;
use App\Models\SafeguardingFlag;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudyAnswer;
use App\Models\StudyChat;
use App\Models\StudyMessage;
use App\Services\Study\StudyConsents;
use App\Services\Study\StudyHelper;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Staff with the safeguarding permission: alerts, transcripts and the study helper's settings. */
class SafeguardingController extends Controller
{
    public function __construct(private StudyHelper $helper) {}

    public function index(Request $request): View
    {
        $flags = SafeguardingFlag::with(['student', 'message'])->where('status', 'open')
            ->orderByRaw("case severity when 'urgent' then 0 else 1 end")->latest('id')->get();

        return view('study.safeguarding', [
            'flags' => $flags,
            'reviewed' => SafeguardingFlag::with(['student', 'reviewer'])->where('status', 'reviewed')->latest('reviewed_at')->take(15)->get(),
            'chats' => StudyChat::with('student')->withCount('messages')->latest('last_message_at')->take(25)->get(),
            'settings' => $this->helper->settings(),
            'classes' => SchoolClass::orderBy('level')->get(),
            'available' => $this->helper->model() !== null,
            'today' => StudyMessage::where('role', 'student')->where('created_at', '>=', now()->startOfDay())->count(),
            'canConfigure' => $request->user()->can('school.settings'),
            'spentMonth' => $this->helper->spentThisMonth(),
            'consent' => $this->consentCounts(),
            'savedAnswers' => StudyAnswer::orderByDesc('uses')->latest('updated_at')->take(20)->get(),
            'savedCount' => StudyAnswer::count(),
            'freeToday' => StudyMessage::where('role', 'helper')->whereIn('model', ['saved answer', 'built-in'])->where('created_at', '>=', now()->startOfDay())->count(),
        ]);
    }

    public function show(SafeguardingFlag $flag): View
    {
        $flag->load('student', 'message.chat.messages', 'reviewer');
        activity()->performedOn($flag->student)->event('safeguarding_viewed')->log('Opened a safeguarding flag');

        return view('study.flag', ['flag' => $flag]);
    }

    public function chat(StudyChat $chat): View
    {
        $chat->load('student', 'messages');
        activity()->performedOn($chat->student)->event('study_chat_viewed')->log('Read a study helper chat');

        return view('study.chat', ['chat' => $chat]);
    }

    public function review(Request $request, SafeguardingFlag $flag): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:2000']]);
        $flag->update(['status' => 'reviewed', 'review_note' => $data['review_note'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        activity()->performedOn($flag->student)->event('safeguarding_reviewed')->withProperties(['flag' => $flag->ulid])->log('Safeguarding flag followed up');

        return redirect()->route('safeguarding.index')->with('status', 'Recorded. Thank you for following this up.');
    }

    public function settings(Request $request, CurrentSchool $current): RedirectResponse
    {
        abort_unless($request->user()->can('school.settings'), 403);
        $data = $request->validate([
            'enabled' => ['boolean'],
            'classes' => ['array'], 'classes.*' => ['integer'],
            'daily_limit' => ['required', 'integer', 'between:1,200'],
            'from_hour' => ['required', 'integer', 'between:0,23'],
            'to_hour' => ['required', 'integer', 'between:1,24', 'gt:from_hour'],
            'parents_can_read' => ['boolean'],
            'keep_days' => ['required', 'integer', 'between:7,365'],
            'child_daily_naira' => ['required', 'integer', 'between:1,5000'],
            'monthly_budget_naira' => ['required', 'integer', 'between:100,10000000'],
            'homework_mode' => ['required', 'in:coach,guided'],
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['parents_can_read'] = $request->boolean('parents_can_read');
        $data['classes'] = SchoolClass::whereIn('id', $data['classes'] ?? [])->pluck('id')->all();
        $current->get()->putSettings(['study_helper' => $data]);
        activity()->causedBy($request->user())->event('study_helper_settings')->withProperties($data)->log('Changed the study helper settings');

        return redirect()->route('safeguarding.index')->with('status', 'Study helper settings saved.');
    }

    /** A wrong or unsuitable saved answer is removed so it is never reused; the next pupil gets a fresh one. */
    public function forgetAnswer(Request $request, StudyAnswer $studyAnswer): RedirectResponse
    {
        $studyAnswer->delete();
        activity()->causedBy($request->user())->event('study_answer_removed')->withProperties(['question' => $studyAnswer->question])->log('Removed a saved study helper answer');

        return back()->with('status', 'Saved answer removed. The next pupil who asks gets a fresh answer.');
    }

    /** Pupils in the classes the helper is open to, and how many have a parent's consent. */
    private function eligible()
    {
        $classes = array_map('intval', $this->helper->settings()['classes']);

        return Student::where('status', 'active')->whereHas('currentEnrollment.classArm', fn ($q) => $q->whereIn('school_class_id', $classes))->get();
    }

    private function consentCounts(): array
    {
        $pupils = $this->eligible();
        $consents = app(StudyConsents::class);

        return ['pupils' => $pupils->count(), 'agreed' => $pupils->filter(fn ($s) => $consents->has($s))->count()];
    }

    /** Send the consent form to the parents of every pupil in the open classes who has not got consent yet. */
    public function askParents(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('school.settings') && $this->helper->settings()['enabled'], 403);
        $consents = app(StudyConsents::class);
        $asked = $this->eligible()->reject(fn ($s) => $consents->has($s))->filter(fn ($s) => $consents->ask($s))->count();
        activity()->causedBy($request->user())->event('study_consent_requested')->withProperties(['pupils' => $asked])->log("Sent the study helper consent form to parents of {$asked} pupils");

        return back()->with('status', $asked ? "Consent form sent to the parents of {$asked} pupil(s)." : 'No new requests sent: parents asked in the last 3 days are not asked again yet.');
    }
}
