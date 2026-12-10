<?php

namespace App\Services\Study;

use App\Mail\SafeguardingAlert;
use App\Models\SafeguardingFlag;
use App\Models\Student;
use App\Models\StudyChat;
use App\Models\StudyMessage;
use App\Models\User;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Messaging\Messenger;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The AI study helper students talk to. Layers of protection, in order:
 * the school turns it on for chosen classes; a parent consents per child;
 * only AI providers whose terms allow children and that do not train on
 * the chats are used; every message is screened before it leaves and every
 * reply before the child sees it; disclosures of harm go to a person, not
 * the AI; the child's name is never sent; limits on hours and messages;
 * staff with the safeguarding permission (and parents, if the school
 * allows) can read every chat; old chats are deleted.
 */
class StudyHelper
{
    public const DEFAULTS = ['enabled' => false, 'classes' => [], 'daily_limit' => 30, 'from_hour' => 6, 'to_hour' => 21, 'parents_can_read' => true, 'keep_days' => 90];

    private const MAX_LENGTH = 600;

    public const URGENT_REPLY = "Thank you for telling me. I'm an AI, so I can't help with this the way a real person can, and you deserve real help.\n\nPlease talk to a teacher, your school counsellor, a parent or another grown-up you trust today. If you are in danger right now, call 112.\n\nA trusted adult at your school has been told so they can check on you. You have done nothing wrong by sharing this.";

    public const BLOCKED_REPLY = "I can't help with that. I'm here for your school work, so let's stick to that. If something is worrying you, please talk to a teacher or a grown-up you trust.";

    public const HELD_REPLY = "I wrote an answer that wasn't right for a study helper, so I've held it back. Could you ask your question another way?";

    public const CONCERN_NOTE = "\n\n(If anyone is being unkind to you, please tell a teacher or a grown-up you trust. You don't have to deal with it alone.)";

    public function __construct(private CurrentSchool $current, private SafetyScreen $screen, private Messenger $messenger) {}

    public function settings(): array
    {
        return array_replace(self::DEFAULTS, (array) $this->current->get()->setting('study_helper', []));
    }

    public function model(): ?AssistantModel
    {
        return ModelChain::forStudents();
    }

    /** Why this student cannot use the helper right now, or null if they can. */
    public function unavailable(Student $student): ?string
    {
        $s = $this->settings();
        $school = $this->current->get();
        $arm = $student->currentEnrollment?->classArm;

        return match (true) {
            ! $school->hasModule('study_helper') || ! $s['enabled'] => 'The study helper is not turned on at your school.',
            ! $arm || ! in_array($arm->school_class_id, array_map('intval', $s['classes']), true) => 'The study helper is not open to your class yet.',
            ! $student->study_consent_at => 'A parent needs to turn on the study helper for you first. They can do it in the parent app, on your page.',
            $this->model() === null => 'The study helper is resting at the moment. Please try again later.',
            ! $this->withinHours($s) => "The study helper is open from {$s['from_hour']}:00 to {$s['to_hour']}:00.",
            $this->usedToday($student) >= (int) $s['daily_limit'] => "You have used today's {$s['daily_limit']} questions. Come back tomorrow!",
            default => null,
        };
    }

    public function usedToday(Student $student): int
    {
        $start = Carbon::now(config('figureedu.timezone'))->startOfDay()->utc();

        return StudyMessage::where('role', 'student')->where('created_at', '>=', $start)
            ->whereIn('study_chat_id', StudyChat::where('student_id', $student->id)->select('id'))->count();
    }

    /** Handle one message from a student; returns the reply saved. */
    public function ask(StudyChat $chat, Student $student, string $text): StudyMessage
    {
        $text = mb_substr(trim($text), 0, self::MAX_LENGTH);
        $check = $this->screen->screenStudent($text);
        // The child's own words are kept for the school to read; only the cleaned text goes to the AI.
        $mine = $chat->messages()->create(['role' => 'student', 'body' => $text, 'screen' => $check['result'] === 'ok' ? null : $check['result']]);
        $chat->update(['title' => $chat->title ?? mb_substr($check['text'], 0, 80), 'last_message_at' => now()]);

        if ($check['result'] === 'urgent') {
            $this->flag($student, $mine, 'urgent', $check['category']);

            return $chat->messages()->create(['role' => 'helper', 'body' => self::URGENT_REPLY, 'model' => 'safety']);
        }
        if ($check['result'] === 'blocked') {
            $this->flag($student, $mine, 'concern', $check['category']);

            return $chat->messages()->create(['role' => 'helper', 'body' => self::BLOCKED_REPLY, 'model' => 'safety']);
        }
        if ($check['result'] === 'concern') {
            $this->flag($student, $mine, 'concern', $check['category']);
        }

        $model = $this->model();
        try {
            $turn = $model->turn($this->instructions($student), $this->history($chat, $check['text']), []);
            $reply = trim($turn->text);
        } catch (Throwable $e) {
            report($e);

            return $chat->messages()->create(['role' => 'notice', 'body' => 'The study helper could not answer just now. Please try again in a minute.']);
        }

        if ($reply === '' || $turn->stopReason === 'refusal' || ! $this->screen->screenReply($reply)) {
            $held = $chat->messages()->create(['role' => 'helper', 'body' => self::HELD_REPLY, 'model' => $turn->model, 'screen' => 'held']);
            $this->flag($student, $mine, 'concern', 'unsafe_reply');

            return $held;
        }

        return $chat->messages()->create([
            'role' => 'helper', 'body' => mb_substr($reply, 0, 4000).($check['result'] === 'concern' ? self::CONCERN_NOTE : ''),
            'model' => mb_substr($turn->model, 0, 40), 'input_tokens' => $turn->usage['input'] ?? 0, 'output_tokens' => $turn->usage['output'] ?? 0,
        ]);
    }

    /** The rules the AI works under. The child is described by class only. */
    public function instructions(Student $student): string
    {
        $class = $student->currentEnrollment?->classArm?->schoolClass?->name ?? 'a school';

        return <<<TXT
You are the FigureEdu study helper for a pupil in {$class} at a Nigerian school. The pupil is a child.

How to help:
- Help with school work only: explaining topics, checking understanding, practice questions, revision tips, reading and writing skills.
- Teach, don't just hand over answers. For homework, give a hint or the first step, then ask the pupil to try the next step. Show full working only after they have tried.
- Match the level of {$class} and the Nigerian (NERDC) curriculum. Use simple British English, short paragraphs, and Nigerian examples where natural.
- If you are not sure, say so. Never invent facts, quotes or sources.

Keeping the child safe:
- Never ask for or repeat personal details: full name, address, phone number, school name, photos, passwords or social media.
- Never take on a personal relationship: no romance, no "best friend" role, no secrets. Do not role-play as a real person.
- Do not discuss sexual content, violence, weapons, drugs, gambling or anything unsuitable for a child, beyond what a school lesson at this level would cover.
- If the pupil seems upset, unsafe, hurt or at risk, or mentions abuse or self-harm: respond with kindness, say you are an AI, and tell them to speak to a teacher or a trusted adult today, and to call 112 if they are in danger. Do not counsel them yourself.
- Never tell the pupil to keep anything from their parents or teachers.
- Keep replies under 200 words unless a worked example needs more.
TXT;
    }

    /** Recent turns of this chat for context (notices left out). */
    private function history(StudyChat $chat, string $latest): array
    {
        $rows = $chat->messages()->whereIn('role', ['student', 'helper'])->whereNull('screen')->latest('id')->skip(1)->take(10)->get()->reverse();
        $messages = $rows->map(fn ($m) => ['role' => $m->role === 'student' ? 'user' : 'assistant', 'content' => $m->body])->values()->all();
        // Providers need turns to alternate, starting with the pupil.
        while ($messages && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }
        $messages[] = ['role' => 'user', 'content' => $latest];

        return array_values(array_reduce($messages, function ($carry, $m) {
            $last = array_key_last($carry);
            if ($last !== null && $carry[$last]['role'] === $m['role']) {
                $carry[$last]['content'] .= "\n".$m['content'];
            } else {
                $carry[] = $m;
            }

            return $carry;
        }, []));
    }

    private function flag(Student $student, StudyMessage $message, string $severity, string $category): SafeguardingFlag
    {
        $flag = SafeguardingFlag::create(['student_id' => $student->id, 'study_message_id' => $message->id, 'severity' => $severity, 'category' => $category]);
        activity()->performedOn($student)->event('safeguarding_flag')->withProperties(['severity' => $severity, 'category' => $category])->log('Study helper raised a safeguarding flag');
        if ($severity === 'urgent') {
            $this->alert($flag, $student);
        }

        return $flag;
    }

    /**
     * Tell the people responsible straight away. The message says who and
     * where to look, not what the child wrote, so nothing sensitive sits in
     * an email or WhatsApp chat. Parents are not told automatically: the
     * concern may be at home, so a trained person decides.
     */
    private function alert(SafeguardingFlag $flag, Student $student): void
    {
        $school = $this->current->get();
        $url = 'https://'.$school->platformHost().'/safeguarding/'.$flag->ulid;
        $arm = $student->currentEnrollment?->classArm?->label();
        $body = "URGENT safeguarding alert at {$school->name}: {$student->fullName()}".($arm ? " ({$arm})" : '')
            .' may be at risk ('.strtolower(SafeguardingFlag::CATEGORIES[$flag->category] ?? $flag->category).'). Please open FigureEdu and follow it up today: '.$url;

        foreach ($this->responders() as $user) {
            if ($user->email) {
                Mail::to($user->email)->queue(new SafeguardingAlert($body));
            }
            if ($user->phone) {
                $this->messenger->send($user->phone, $body, 'safeguarding');
            }
        }
    }

    /** @return Collection<int, User> */
    public function responders()
    {
        return User::where('is_active', true)->get()->filter(fn (User $u) => $u->can('safeguarding.review'))->values();
    }

    /** Delete chats past the school's keep period, except ones with open flags. */
    public function prune(): int
    {
        $days = (int) $this->settings()['keep_days'];
        $flagged = SafeguardingFlag::where('status', 'open')->whereNotNull('study_message_id')->with('message')->get()->pluck('message.study_chat_id')->filter();

        return StudyChat::where('last_message_at', '<', now()->subDays($days))->whereNotIn('id', $flagged)->delete();
    }

    private function withinHours(array $s): bool
    {
        $hour = (int) Carbon::now(config('figureedu.timezone'))->format('G');

        return $hour >= (int) $s['from_hour'] && $hour < (int) $s['to_hour'];
    }
}
