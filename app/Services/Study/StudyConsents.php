<?php

namespace App\Services\Study;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudyConsent;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The parent consent form for the study helper: what parents agree to, the
 * record of each decision, and the automatic request sent to parents when a
 * child tries to use the helper without consent.
 */
class StudyConsents
{
    /** Change this when the form's meaning changes: parents are then asked again. */
    public const FORM_VERSION = '2026-12.2';

    /** What changed in each version, shown to parents asked to agree again. */
    public const CHANGES = [
        '2026-12.2' => 'Added: the helper can now explain in Pidgin, Yoruba, Igbo or Hausa, homework is coached rather than done for the pupil, and you can have chats deleted at any time.',
    ];

    private const ASK_EVERY_DAYS = 3;

    public function __construct(private CurrentSchool $current, private Messenger $messenger) {}

    public function has(Student $student): bool
    {
        return $student->study_consent_at !== null && $student->study_consent_version === self::FORM_VERSION;
    }

    /** The form, in plain words. @return list<string> */
    public function terms(Student $student, array $settings): array
    {
        $name = $student->first_name;
        $school = $this->current->get()->name;

        return [
            "The study helper is an AI tutor. {$name} can ask it about school work after signing in with their admission number and practice PIN.",
            'It gives hints and explanations rather than ready-made homework answers. It can explain in English, Pidgin, Yoruba, Igbo or Hausa. It can make mistakes, so it does not replace teachers.',
            "Messages are answered by Claude, an AI service from Anthropic. {$name}'s name and school are never sent to it, only the class (for example \"JSS 1\"), and Anthropic does not use the messages to train its AI.",
            'Messages are checked before and after the AI sees them. Anything unsuitable for a child is refused. Phone numbers, addresses and emails are removed.',
            "If {$name} writes something that suggests they may be at risk, the message is not sent to the AI. {$name} is told to speak to a trusted adult, and {$school}'s safeguarding lead is alerted to follow up. The school decides how and when to involve parents.",
            "{$school}'s safeguarding staff can read all chats".($settings['parents_can_read'] ? ', and you can read your child\'s chats in this app' : '').'. Chats are deleted after '.$settings['keep_days'].' days, unless a safeguarding concern is still being followed up. You can have them deleted sooner on this page at any time.',
            "There are daily limits ({$settings['daily_limit']} questions) and opening hours ({$settings['from_hour']}:00 to {$settings['to_hour']}:00).",
            'You can turn it off at any time on this page. Turning it off stops new chats straight away.',
        ];
    }

    public function record(Student $student, Guardian $guardian, User $user, bool $given, Request $request): void
    {
        $student->update([
            'study_consent_at' => $given ? now() : null,
            'study_consent_guardian_id' => $given ? $guardian->id : null,
            'study_consent_version' => $given ? self::FORM_VERSION : null,
        ]);
        StudyConsent::create([
            'student_id' => $student->id, 'guardian_id' => $guardian->id, 'user_id' => $user->id,
            'action' => $given ? 'given' : 'withdrawn', 'form_version' => self::FORM_VERSION,
            'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 200),
        ]);
        Cache::forget($this->askKey($student));
    }

    /**
     * Ask the child's parents to read the form and decide. At most once every
     * few days per child, so a child pressing the button cannot spam them.
     */
    public function ask(Student $student): bool
    {
        if ($this->has($student) || ! Cache::add($this->askKey($student), true, now()->addDays(self::ASK_EVERY_DAYS))) {
            return false;
        }
        $school = $this->current->get();
        $url = route('portal.study.consent.form', $student);
        $sent = false;
        $body = $student->study_consent_at
            ? "{$school->name}: we have updated the AI study helper consent form. {$student->first_name} can use the helper again once a parent reads the changes and agrees: {$url}"
            : "{$school->name}: {$student->first_name} would like to use the AI study helper for school work. "
                ."It needs a parent's consent first. Please read the short form and agree or decline here: {$url}";
        foreach ($student->guardians()->whereNotNull('phone')->get() as $guardian) {
            $this->messenger->send($guardian->phone, $body, 'study_consent');
            $sent = true;
        }
        $sent && activity()->performedOn($student)->event('study_consent_requested')->log('Asked parents to consent to the study helper');

        return $sent;
    }

    public function asked(Student $student): bool
    {
        return Cache::has($this->askKey($student));
    }

    private function askKey(Student $student): string
    {
        return 'study-consent-ask:'.$student->school_id.':'.$student->id;
    }
}
