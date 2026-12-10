<?php

namespace App\Services\Study;

use App\Mail\SafeguardingAlert;
use App\Mail\StaffDigest;
use App\Models\LessonNote;
use App\Models\SafeguardingFlag;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudyAnswer;
use App\Models\StudyChat;
use App\Models\StudyMessage;
use App\Models\User;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Assistant\Llm\ModelTurn;
use App\Services\Messaging\Messenger;
use App\Support\AiCost;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
    public const DEFAULTS = ['enabled' => false, 'classes' => [], 'daily_limit' => 30, 'from_hour' => 6, 'to_hour' => 21, 'parents_can_read' => true, 'keep_days' => 90,
        'child_daily_naira' => 20, 'monthly_budget_naira' => 20000, 'homework_mode' => 'coach'];

    /** Languages a pupil may choose for explanations. Subject terms stay in English, as exams are in English. */
    public const LANGUAGES = ['en' => 'English', 'pcm' => 'Pidgin', 'yo' => 'Yoruba', 'ig' => 'Igbo', 'ha' => 'Hausa'];

    /** The AI starts its reply with this when it sees a pupil may be at risk, in any language. */
    public const RISK_MARKER = '[[SAFEGUARD]]';

    private const MAX_LENGTH = 600;

    public const RESTING_REPLY = "The study helper is having a short rest and couldn't answer. Please try again in a few minutes. Meanwhile, look at your class notes or ask your teacher.";

    public const NEEDS_CONSENT = 'A parent needs to agree before you can use the study helper.';

    public const URGENT_REPLY = "Thank you for telling me. I'm an AI, so I can't help with this the way a real person can, and you deserve real help.\n\nPlease talk to a teacher, your school counsellor, a parent or another grown-up you trust today. If you are in danger right now, call 112.\n\nA trusted adult at your school has been told so they can check on you. You have done nothing wrong by sharing this.";

    public const BLOCKED_REPLY = "I can't help with that. I'm here for your school work, so let's stick to that. If something is worrying you, please talk to a teacher or a grown-up you trust.";

    public const HELD_REPLY = "I wrote an answer that wasn't right for a study helper, so I've held it back. Could you ask your question another way?";

    public const CONCERN_NOTE = "\n\n(If anyone is being unkind to you, please tell a teacher or a grown-up you trust. You don't have to deal with it alone.)";

    public function __construct(private CurrentSchool $current, private SafetyScreen $screen, private Messenger $messenger, private QuickAnswers $quick) {}

    public function settings(): array
    {
        return array_replace(self::DEFAULTS, (array) ($this->current->get()?->setting('study_helper', []) ?? []));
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
            ! app(StudyConsents::class)->has($student) => self::NEEDS_CONSENT,
            $this->model() === null || Cache::has(self::OUT_OF_CREDIT) => 'The study helper is resting at the moment. Please try again later.',
            ! $this->withinHours($s) => "The study helper is open from {$s['from_hour']}:00 to {$s['to_hour']}:00.",
            $this->usedToday($student) >= (int) $s['daily_limit'] => "You have used today's {$s['daily_limit']} questions. Come back tomorrow!",
            $this->spentToday($student) >= (int) $s['child_daily_naira'] * 100 => "You have used today's study time. Come back tomorrow!",
            $this->spentThisMonth() >= (int) $s['monthly_budget_naira'] * 100 => 'The study helper is resting until next month. Your school can raise its monthly limit.',
            default => null,
        };
    }

    public function usedToday(Student $student): int
    {
        $start = Carbon::now(config('figureedu.timezone'))->startOfDay()->utc();

        return StudyMessage::where('role', 'student')->where('created_at', '>=', $start)
            ->whereIn('study_chat_id', StudyChat::where('student_id', $student->id)->select('id'))->count();
    }

    public const OUT_OF_CREDIT = 'study-ai-out-of-credit';

    /** The AI account has run out of prepaid credit (a platform matter, not the school's). */
    public static function isOutOfCredit(Throwable $e): bool
    {
        return (bool) preg_match('/credit balance|billing|insufficient (funds|credit|quota)|payment required|quota exceeded/i', $e->getMessage());
    }

    /** Pause the helper for an hour, so pupils see "resting" instead of failures, and tell the platform team (at most every 6 hours). */
    private function outOfCredit(): void
    {
        Cache::put(self::OUT_OF_CREDIT, true, now()->addHour());
        if (! Cache::add('study-ai-credit-alert', true, now()->addHours(6))) {
            return;
        }
        $admins = User::withoutGlobalScopes()->where('is_platform_admin', true)->where('is_active', true)->whereNotNull('email')->get();
        foreach ($admins as $admin) {
            Mail::to($admin->email)->queue(new StaffDigest('Top up AI credit: the study helper has stopped', [
                'The AI provider for the student study helper says the account is out of credit.',
                'Pupils see "resting" and get saved answers where possible. It retries every hour.',
                'Top up the Anthropic account (Claude Console, Billing), then nothing else is needed.',
            ], 'https://console.anthropic.com/settings/billing', 'Open Claude Console billing'));
        }
    }

    /** Kobo spent on this student's answers today. */
    public function spentToday(Student $student): int
    {
        $start = Carbon::now(config('figureedu.timezone'))->startOfDay()->utc();

        return (int) StudyMessage::where('created_at', '>=', $start)
            ->whereIn('study_chat_id', StudyChat::where('student_id', $student->id)->select('id'))->sum('cost_kobo');
    }

    /** Kobo the whole school has spent on the study helper this calendar month. */
    public function spentThisMonth(): int
    {
        $start = Carbon::now(config('figureedu.timezone'))->startOfMonth()->utc();

        return (int) StudyMessage::where('created_at', '>=', $start)->sum('cost_kobo');
    }

    /** Tell the people who set the budget when 80% and then all of it is used (once each a month). */
    private function watchBudget(): void
    {
        $budget = (int) $this->settings()['monthly_budget_naira'] * 100;
        $spent = $this->spentThisMonth();
        $school = $this->current->get();
        foreach ([100, 80] as $level) {
            if ($budget > 0 && $spent * 100 >= $budget * $level) {
                $key = 'study-budget:'.$school->id.':'.now(config('figureedu.timezone'))->format('Ym').':'.$level;
                if (Cache::add($key, true, now()->addDays(32))) {
                    $heading = $level === 100 ? 'The study helper has used this month\'s AI budget' : 'The study helper has used 80% of this month\'s AI budget';
                    $lines = ['Spent so far: '.Money::format($spent).' of '.Money::format($budget).'.',
                        $level === 100 ? 'Students will see "resting until next month" until you raise the limit.' : 'At 100%, students will see "resting until next month".'];
                    foreach ($this->owners() as $owner) {
                        Mail::to($owner->email)->queue(new StaffDigest($heading, $lines, route('safeguarding.index'), 'Study helper settings'));
                    }
                }

                return;
            }
        }
    }

    private function owners()
    {
        return User::where('is_active', true)->whereNotNull('email')->get()->filter(fn (User $u) => $u->can('school.settings'));
    }

    /** Handle one message from a student; returns the reply saved. */
    public function ask(StudyChat $chat, Student $student, string $text, string $language = 'en'): StudyMessage
    {
        $language = array_key_exists($language, self::LANGUAGES) ? $language : 'en';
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

        // No tokens needed: built-in answers about the helper, then a saved answer to the same opening question.
        $settings = $this->settings();
        if ($check['result'] !== 'concern' && ($quick = $this->quick->builtIn($check['text'], $settings, max(0, (int) $settings['daily_limit'] - $this->usedToday($student))))) {
            return $chat->messages()->create(['role' => 'helper', 'body' => $quick, 'model' => 'built-in']);
        }
        $level = ($student->currentEnrollment?->classArm?->schoolClass?->name ?? 'unknown').($language === 'en' ? '' : ' · '.self::LANGUAGES[$language]);
        $opening = $check['result'] === 'ok' && $chat->messages()->where('role', 'student')->count() === 1;
        if ($opening && ($saved = $this->quick->find($level, $check['text']))) {
            $saved->increment('uses');

            return $chat->messages()->create(['role' => 'helper', 'body' => $saved->answer, 'model' => 'saved answer']);
        }

        $model = $this->model();
        try {
            $turn = $model->turn($this->instructions($student, $language), $this->history($chat, $check['text']), []);
            $reply = trim($turn->text);
        } catch (Throwable $e) {
            report($e);
            if (self::isOutOfCredit($e)) {
                $this->outOfCredit();
            }
            // A saved answer to the same question is better than nothing, even mid-chat.
            if ($check['result'] === 'ok' && ($saved = $this->quick->find($level, $check['text']))) {
                $saved->increment('uses');

                return $chat->messages()->create(['role' => 'helper', 'body' => $saved->answer, 'model' => 'saved answer']);
            }

            return $chat->messages()->create(['role' => 'notice', 'body' => self::RESTING_REPLY]);
        }

        // The keyword screen knows English and Pidgin; the AI flags risk it sees in any language.
        if (str_contains($reply, self::RISK_MARKER)) {
            $mine->update(['screen' => 'urgent']);
            $safe = $chat->messages()->create(['role' => 'helper', 'body' => self::URGENT_REPLY, 'screen' => 'held'] + $this->usage($turn));
            $this->flag($student, $mine, 'urgent', 'ai_noticed');
            $this->watchBudget();

            return $safe;
        }

        if ($reply === '' || $turn->stopReason === 'refusal' || ! $this->screen->screenReply($reply)) {
            $held = $chat->messages()->create(['role' => 'helper', 'body' => self::HELD_REPLY, 'screen' => 'held'] + $this->usage($turn));
            $this->flag($student, $mine, 'concern', 'unsafe_reply');
            $this->watchBudget();

            return $held;
        }

        $answer = $chat->messages()->create([
            'role' => 'helper', 'body' => mb_substr($reply, 0, 4000).($check['result'] === 'concern' ? self::CONCERN_NOTE : ''),
        ] + $this->usage($turn));
        if ($opening) {
            $this->quick->remember($level, $check['text'], $answer->body);
        }
        $this->watchBudget();

        return $answer;
    }

    private function usage(ModelTurn $turn): array
    {
        $in = (int) ($turn->usage['input'] ?? 0);
        $out = (int) ($turn->usage['output'] ?? 0);

        return ['model' => mb_substr((string) $turn->model, 0, 40), 'input_tokens' => $in, 'output_tokens' => $out, 'cost_kobo' => AiCost::kobo($turn->model, $in, $out)];
    }

    /** The rules the AI works under. The child is described by class only. */
    public function instructions(Student $student, string $language = 'en'): string
    {
        return $this->instructionsFor($student->currentEnrollment?->classArm?->schoolClass, $language);
    }

    /** The same rules for a class rather than a pupil (used by the language check). */
    public function instructionsFor(?SchoolClass $schoolClass, string $language = 'en'): string
    {
        $class = $schoolClass?->name ?? 'a school';
        $exam = self::examFor($class);
        $topics = $schoolClass?->id ? $this->recentTopics($schoolClass->id) : '';
        $homework = $this->settings()['homework_mode'] === 'coach'
            ? '- Homework and assignments: never write the answer, essay, composition or project for the pupil, even if they insist or say a teacher allowed it. For a maths or science problem, work through a similar example with different numbers, then ask the pupil to solve theirs and check their attempt. For writing, help them plan (ideas, outline, opening sentence) and give feedback on what they write.'
            : '- Homework: give a hint or the first step first. Show full working only after the pupil has tried.';
        $languageRule = $language === 'en'
            ? '- Use simple British English.'
            : '- Explain in '.self::LANGUAGES[$language].', in simple words a child understands. Keep key subject terms (for example "photosynthesis", "denominator") in English and explain them, because exams are written in English. If the pupil writes in English, you may answer in English.';

        $marker = self::RISK_MARKER;

        return <<<TXT
You are the FigureEdu study helper for a pupil in {$class} at a Nigerian school. The pupil is a child.

How to help:
- Help with school work only: explaining topics, checking understanding, practice questions, revision tips, reading and writing skills.
- Teach, don't just hand over answers. Ask a short question back so the pupil does the thinking.
{$homework}
- Follow the Nigerian (NERDC) curriculum at the level of {$class}.{$exam} Use Nigerian examples (naira, local foods, places) where natural.
{$languageRule}
- If you are not sure, say so. Never invent facts, quotes or sources.
{$topics}
Keeping the child safe:
- Never ask for or repeat personal details: full name, address, phone number, school name, photos, passwords or social media.
- Never take on a personal relationship: no romance, no "best friend" role, no secrets. Do not role-play as a real person.
- Do not discuss sexual content, violence, weapons, drugs, gambling or anything unsuitable for a child, beyond what a school lesson at this level would cover.
- If the pupil, in any language, says or hints that they are being hurt, abused, touched, threatened, are thinking of hurting themselves, or that an adult is asking them for secrets, photos or to meet: start your reply with {$marker} and nothing else on that line. The school's safeguarding lead is told; you do not need to counsel them.
- Never tell the pupil to keep anything from their parents or teachers.
- Keep replies under 200 words unless a worked example needs more.
TXT;
    }

    /** The exam a class works towards, for the AI's sense of level and style. */
    public static function examFor(string $class): string
    {
        $c = strtolower($class);

        return match (true) {
            (bool) preg_match('/\b(ss|sss|senior)\s*3\b/', $c) => ' The pupil is preparing for WAEC and NECO (SSCE): use that exam\'s style for practice questions.',
            (bool) preg_match('/\b(ss|sss|senior)\b/', $c) => ' The pupil is working towards WAEC and NECO (SSCE).',
            (bool) preg_match('/\b(jss|js|junior)\s*3\b/', $c) => ' The pupil is preparing for the BECE (Junior WAEC): use that exam\'s style for practice questions.',
            (bool) preg_match('/\b(jss|js|junior)\b/', $c) => ' The pupil is working towards the BECE (Junior WAEC).',
            (bool) preg_match('/\b(primary|basic)\s*[56]\b/', $c) => ' The pupil may be preparing for the Common Entrance (NCEE).',
            default => '',
        };
    }

    /** Topics this class was taught in the last three weeks (titles only, from lesson notes), to anchor explanations. */
    private function recentTopics(int $classId): string
    {
        $notes = LessonNote::with('subject')->where('school_class_id', $classId)->where('status', '!=', 'returned')
            ->where('week_starting', '>=', now()->subWeeks(3)->startOfWeek())->latest('week_starting')->take(8)->get();
        if ($notes->isEmpty()) {
            return '';
        }

        return '- Recently taught in this class (relate to these when relevant): '.$notes->map(fn ($n) => ($n->subject?->name ?? 'Lesson').': '.$n->topic)->unique()->join('; ').".\n";
    }

    /** Recent turns of this chat for context (notices left out). */
    private function history(StudyChat $chat, string $latest): array
    {
        $rows = $chat->messages()->whereIn('role', ['student', 'helper'])->whereNull('screen')->latest('id')->skip(1)->take(6)->get()->reverse(); // the last few turns are enough context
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

    public const REPORT_REASONS = [
        'wrong' => 'It looks wrong',
        'confusing' => "I don't understand it",
        'upsetting' => 'It upset me or is not right for school',
    ];

    /**
     * The pupil reports a helper reply. Safeguarding staff see it with the
     * whole chat, and any saved copy of the answer is forgotten at once so no
     * other pupil gets it while it is checked.
     */
    public function report(StudyMessage $message, Student $student, string $reason, ?string $note = null): SafeguardingFlag
    {
        $forgotten = StudyAnswer::where('answer', $message->body)->get();
        $forgotten->each->delete();
        $message->update(['screen' => 'reported']);
        $detail = self::REPORT_REASONS[$reason].($note ? ': '.mb_substr(trim($note), 0, 250) : '')
            .($forgotten->isNotEmpty() ? ' (saved answer removed)' : '');
        $flag = SafeguardingFlag::create(['student_id' => $student->id, 'study_message_id' => $message->id, 'severity' => 'concern',
            'category' => 'reported_answer', 'detail' => mb_substr($detail, 0, 400)]);
        activity()->performedOn($student)->event('study_answer_reported')->withProperties(['reason' => $reason, 'saved_removed' => $forgotten->count()])->log('Pupil reported a study helper answer');

        return $flag;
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
