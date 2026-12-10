<?php

namespace App\Services\Messaging;

use App\Models\ChatPost;
use App\Models\ChatRead;
use App\Models\ChatThread;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The in-app inbox between the school and parents.
 *
 * - "Everyone" channel: the whole school. Staff with chat.manage post.
 * - Class channels: one per arm, for its parents; the class and subject
 *   teachers of that arm post.
 * - Direct threads: one per family, private between the parent and staff.
 *
 * Posting is free. WhatsApp or SMS is used only as a nudge when a parent
 * hasn't opened a direct message after a while, at most once a day per
 * thread, or when staff ask for an announcement to go out on WhatsApp too.
 */
class ParentChat
{
    public function __construct(private CurrentSchool $current, private Messenger $messenger) {}

    public function general(): ChatThread
    {
        return ChatThread::firstOrCreate(['kind' => 'general'], ['parents_can_post' => false]);
    }

    public function forArm(ClassArm $arm): ChatThread
    {
        return ChatThread::firstOrCreate(['kind' => 'class', 'class_arm_id' => $arm->id], ['parents_can_post' => false]);
    }

    public function forFamily(Guardian $guardian): ChatThread
    {
        return ChatThread::firstOrCreate(['kind' => 'direct', 'guardian_id' => $guardian->id], ['parents_can_post' => true]);
    }

    /** An unsaved family thread, for permission checks without creating rows. */
    public function forFamilyDraft(Guardian $guardian): ChatThread
    {
        return ChatThread::where(['kind' => 'direct', 'guardian_id' => $guardian->id])->first()
            ?? new ChatThread(['kind' => 'direct', 'guardian_id' => $guardian->id]);
    }

    /** The parent's guardian records in this school (usually one). */
    private function guardians(User $user): Collection
    {
        return Guardian::where('user_id', $user->id)->get();
    }

    /** Arm ids of the parent's children this session. */
    private function parentArmIds(User $user): Collection
    {
        $studentIds = DB::table('guardian_student')->whereIn('guardian_id', $this->guardians($user)->pluck('id'))->pluck('student_id');

        return Enrollment::whereIn('student_id', $studentIds)->where('academic_session_id', Term::current()?->academic_session_id)->pluck('class_arm_id')->unique();
    }

    /** Arm ids a staff member may post in: those they class-teach or teach a subject in; every arm for chat.manage. */
    private function staffArmIds(User $user): Collection
    {
        if ($user->can('chat.manage')) {
            return ClassArm::pluck('id');
        }
        $staff = Staff::where('user_id', $user->id)->first();
        if (! $staff) {
            return collect();
        }

        return ClassArm::where('class_teacher_id', $staff->id)->pluck('id')
            ->merge(TeacherAssignment::where('staff_id', $staff->id)->pluck('class_arm_id'))->unique()->values();
    }

    public function isParent(User $user): bool
    {
        return $user->can('portal.view') && ! $user->can('messages.view') && ! $user->can('chat.manage');
    }

    /** Threads a parent sees: everyone, their children's classes, and their own family thread. */
    public function parentThreads(User $user): Collection
    {
        $threads = collect([$this->general()]);
        foreach (ClassArm::whereIn('id', $this->parentArmIds($user))->get() as $arm) {
            $threads->push($this->forArm($arm));
        }
        foreach ($this->guardians($user) as $guardian) {
            $threads->push($this->forFamily($guardian));
        }

        return $threads->each->load('classArm.schoolClass', 'guardian');
    }

    /** Threads a staff member sees, most recent first. */
    public function staffThreads(User $user, ?string $search = null): Collection
    {
        $arms = $this->staffArmIds($user);
        $channels = collect([$this->general()]);
        foreach (ClassArm::with('schoolClass')->whereIn('id', $arms)->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name]) as $arm) {
            $channels->push($this->forArm($arm));
        }
        $direct = ChatThread::with('guardian')->where('kind', 'direct')->whereNotNull('last_post_at')
            ->when(! $user->can('chat.manage') && ! $user->can('messages.send'), fn ($q) => $q->whereIn('guardian_id', $this->guardiansOfArms($arms)))
            ->when($search, fn ($q, $s) => $q->whereHas('guardian', fn ($g) => $g->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', '%'.ltrim($s, '0').'%')))
            ->orderByDesc('last_post_at')->limit(100)->get();

        return $channels->each->load('classArm.schoolClass')->concat($direct);
    }

    private function guardiansOfArms(Collection $armIds): Collection
    {
        $students = Enrollment::whereIn('class_arm_id', $armIds)->where('academic_session_id', Term::current()?->academic_session_id)->pluck('student_id');

        return DB::table('guardian_student')->whereIn('student_id', $students)->pluck('guardian_id')->unique();
    }

    public function canView(User $user, ChatThread $thread): bool
    {
        if ($this->isParent($user)) {
            return match ($thread->kind) {
                'general' => true,
                'class' => $this->parentArmIds($user)->contains($thread->class_arm_id),
                default => $this->guardians($user)->contains('id', $thread->guardian_id),
            };
        }

        return match ($thread->kind) {
            'general' => $user->can('messages.view') || $user->can('chat.manage') || $this->staffArmIds($user)->isNotEmpty(),
            'class' => $this->staffArmIds($user)->contains($thread->class_arm_id),
            default => $user->can('chat.manage') || $user->can('messages.send') || $this->guardiansOfArms($this->staffArmIds($user))->contains($thread->guardian_id),
        };
    }

    public function canPost(User $user, ChatThread $thread): bool
    {
        if (! $this->canView($user, $thread)) {
            return false;
        }
        if ($this->isParent($user)) {
            return $thread->isDirect() || $thread->parents_can_post;
        }

        return $thread->kind !== 'general' || $user->can('chat.manage');
    }

    public function post(ChatThread $thread, User $user, string $body, bool $alsoWhatsApp = false): ChatPost
    {
        if (! $this->canPost($user, $thread)) {
            throw new RuntimeException($this->isParent($user) ? 'Only the school posts in this channel. Use "Message the school" to write to them.' : 'You cannot post here.');
        }
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Type a message first.');
        }

        $post = DB::transaction(function () use ($thread, $user, $body) {
            $post = $thread->posts()->create(['user_id' => $user->id, 'author' => $this->isParent($user) ? 'parent' : 'staff', 'body' => $body]);
            $thread->update(['last_post_at' => now()]);
            $this->markRead($thread, $user, $post->id);

            return $post;
        });

        if ($alsoWhatsApp && ! $this->isParent($user)) {
            $this->broadcast($thread, $body);
        }

        return $post;
    }

    /** Announcements that should also go out by WhatsApp/SMS (paid). @return int sent */
    private function broadcast(ChatThread $thread, string $body): int
    {
        $school = $this->current->get();
        $guardians = match ($thread->kind) {
            'general' => Guardian::whereHas('students', fn ($q) => $q->where('status', 'active'))->get(),
            'class' => Guardian::whereIn('id', $this->guardiansOfArms(collect([$thread->class_arm_id])))->get(),
            default => Guardian::whereKey($thread->guardian_id)->get(),
        };
        $text = Str::limit($body, 600)."\n— {$school->name}. Reply in the app: ".route('portal.inbox');
        $sent = 0;
        foreach ($guardians->unique('phone') as $g) {
            $this->messenger->send($g->phone, $text, 'chat', ['guardian_id' => $g->id]);
            $sent++;
        }

        return $sent;
    }

    public function markRead(ChatThread $thread, User $user, ?int $upTo = null): void
    {
        $upTo ??= (int) $thread->posts()->max('id');
        $read = ChatRead::firstOrNew(['chat_thread_id' => $thread->id, 'user_id' => $user->id]);
        if ((int) $read->last_read_post_id < $upTo) {
            $read->last_read_post_id = $upTo;
            $read->save();
        }
    }

    /** Unread posts per thread id for this user (posts by others only). @return array<int, int> */
    public function unread(User $user, Collection $threads): array
    {
        if ($threads->isEmpty()) {
            return [];
        }
        $reads = ChatRead::where('user_id', $user->id)->whereIn('chat_thread_id', $threads->pluck('id'))->pluck('last_read_post_id', 'chat_thread_id');
        $counts = [];
        foreach ($threads as $t) {
            $counts[$t->id] = ChatPost::where('chat_thread_id', $t->id)->whereNull('hidden_at')->where('id', '>', (int) ($reads[$t->id] ?? 0))
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->count();
        }

        return $counts;
    }

    /** Total unread for the staff menu badge: direct threads only (channels are mostly the school's own posts). */
    public function staffUnreadDirect(User $user): int
    {
        $threads = ChatThread::where('kind', 'direct')->whereNotNull('last_post_at')->where('last_post_at', '>=', now()->subDays(30))->get(['id']);

        return array_sum($this->unread($user, $threads));
    }

    /**
     * Nudge parents who haven't opened a direct message from the school
     * within the school's wait time. One reminder per thread per day.
     *
     * @return int reminders sent
     */
    public function nudgeUnread(): int
    {
        $school = $this->current->get();
        $after = (int) $school->setting('chat.nudge_after_minutes', 60);
        if ($after <= 0) {
            return 0;
        }
        $sent = 0;
        $posts = ChatPost::with('thread.guardian')->where('author', 'staff')->whereNull('hidden_at')->whereNull('nudged_at')
            ->where('created_at', '<=', now()->subMinutes($after))->where('created_at', '>=', now()->subDays(3))
            ->whereHas('thread', fn ($q) => $q->where('kind', 'direct'))->orderBy('id')->get()->groupBy('chat_thread_id');

        foreach ($posts as $threadPosts) {
            $thread = $threadPosts->first()->thread;
            $guardian = $thread->guardian;
            $latest = $threadPosts->last();
            $readUpTo = $guardian?->user_id ? (int) ChatRead::where(['chat_thread_id' => $thread->id, 'user_id' => $guardian->user_id])->value('last_read_post_id') : 0;
            $recentNudge = ChatPost::where('chat_thread_id', $thread->id)->where('nudged_at', '>=', now()->subDay())->exists();
            $ids = $threadPosts->pluck('id');
            if ($guardian && $readUpTo < $latest->id && ! $recentNudge) {
                $this->messenger->send($guardian->phone, Templates::render('chat_nudge', [
                    'school' => $school->name, 'excerpt' => Str::limit($latest->body, 120), 'link' => route('portal.inbox'),
                ]), 'chat', ['guardian_id' => $guardian->id]);
                $sent++;
            }
            ChatPost::whereIn('id', $ids)->update(['nudged_at' => now()]);
        }

        return $sent;
    }
}
