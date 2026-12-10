<?php

namespace App\Http\Controllers;

use App\Models\ChatPost;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Services\Messaging\ParentChat;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Parent chat, for both sides: staff see channels and family threads in two
 * panes; parents see the same threads in the portal. New posts arrive by
 * polling, so it works on any phone without extra infrastructure.
 */
class ChatController extends Controller
{
    public function __construct(private ParentChat $chat) {}

    private function authorise(Request $request, ChatThread $thread): void
    {
        $this->staffOnly($request);
        abort_unless($this->chat->canView($request->user(), $thread), 404);
    }

    /** Parents use the portal routes; the staff screens are closed to them. */
    private function staffOnly(Request $request): void
    {
        abort_if(! $this->portal($request) && $this->chat->isParent($request->user()), 403);
    }

    private function portal(Request $request): bool
    {
        return $request->routeIs('portal.*');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $this->staffOnly($request);
        $user = $request->user();
        if ($this->portal($request)) {
            $threads = $this->chat->parentThreads($user);

            return view('chat.portal-index', ['threads' => $threads, 'unread' => $this->chat->unread($user, $threads)]);
        }
        $threads = $this->chat->staffThreads($user, $request->query('q'));
        $first = $threads->first(fn ($t) => $t->isDirect()) ?? $threads->first();

        return $first && ! $request->query('q') ? redirect()->route('chat.show', $first) : $this->staffView($request, $threads, null);
    }

    public function show(Request $request, ChatThread $thread): View
    {
        $this->authorise($request, $thread);
        $user = $request->user();
        $this->chat->markRead($thread, $user);
        if ($this->portal($request)) {
            return view('chat.portal-show', ['thread' => $thread, 'posts' => $this->posts($thread), 'canPost' => $this->chat->canPost($user, $thread)]);
        }

        return $this->staffView($request, $this->chat->staffThreads($user, $request->query('q')), $thread);
    }

    private function staffView(Request $request, $threads, ?ChatThread $thread): View
    {
        $user = $request->user();

        return view('chat.staff', [
            'threads' => $threads, 'thread' => $thread, 'unread' => $this->chat->unread($user, $threads),
            'posts' => $thread ? $this->posts($thread) : collect(),
            'canPost' => $thread && $this->chat->canPost($user, $thread),
            'family' => $thread?->isDirect() ? $thread->guardian->load('students.currentEnrollment.classArm') : null,
        ]);
    }

    private function posts(ChatThread $thread, int $after = 0)
    {
        return $thread->posts()->with('user')->whereNull('hidden_at')->where('id', '>', $after)->latest('id')->limit(200)->get()->reverse()->values();
    }

    /** JSON for the conversation: posts newer than ?after. */
    public function poll(Request $request, ChatThread $thread): JsonResponse
    {
        $this->authorise($request, $thread);
        $posts = $this->posts($thread, (int) $request->query('after', 0));
        if ($posts->isNotEmpty()) {
            $this->chat->markRead($thread, $request->user(), $posts->last()->id);
        }

        return response()->json(['posts' => $posts->map(fn (ChatPost $p) => $this->present($p, $request))->values()]);
    }

    public static function presentPost(ChatPost $p, int $viewerId, bool $forParent): array
    {
        $tz = config('figureedu.timezone');

        return [
            'id' => $p->id, 'body' => $p->body, 'mine' => $p->user_id === $viewerId, 'author' => $p->author,
            'name' => $p->author === 'staff' ? ($forParent ? ($p->user?->name ?? 'The school') : ($p->user?->name ?? 'Staff')) : ($p->user?->name ?? $p->thread?->guardian?->name ?? 'Parent'),
            'time' => $p->created_at->timezone($tz)->format($p->created_at->isToday() ? 'g:ia' : 'j M, g:ia'),
        ];
    }

    private function present(ChatPost $p, Request $request): array
    {
        return self::presentPost($p, $request->user()->id, $this->portal($request));
    }

    public function store(Request $request, ChatThread $thread): RedirectResponse|JsonResponse
    {
        $this->authorise($request, $thread);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'whatsapp' => ['boolean']]);
        try {
            $post = $this->chat->post($thread, $request->user(), $data['body'], $request->boolean('whatsapp'));
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['post' => $this->present($post->load('user'), $request)])
            : back()->with('status', $request->boolean('whatsapp') ? 'Posted, and sent by WhatsApp.' : null);
    }

    /** Parents a staff member may message, for the picker. */
    public function families(Request $request): JsonResponse
    {
        $this->staffOnly($request);
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $user = $request->user();
        $results = Guardian::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', '%'.ltrim($q, '0').'%'))
            ->orderBy('name')->limit(25)->get()
            ->filter(fn (Guardian $g) => $this->chat->canView($user, $this->chat->forFamilyDraft($g)))->take(8)
            ->map(fn (Guardian $g) => ['id' => $g->ulid, 'name' => $g->name, 'phone' => Phone::local($g->phone)])->values();

        return response()->json(['results' => $results]);
    }

    /** Start (or open) the private thread with a family. */
    public function start(Request $request): RedirectResponse
    {
        $this->staffOnly($request);
        $data = $request->validate(['guardian' => ['required', 'string']]);
        $guardian = Guardian::where('ulid', $data['guardian'])->firstOrFail();
        $thread = $this->chat->forFamily($guardian);
        $this->authorise($request, $thread);

        return redirect()->route('chat.show', $thread);
    }

    public function settings(Request $request, ChatThread $thread): RedirectResponse
    {
        abort_unless($request->user()->can('chat.manage') && ! $thread->isDirect(), 403);
        $thread->update(['parents_can_post' => $request->boolean('parents_can_post')]);

        return back()->with('status', $thread->parents_can_post ? 'Parents can now post in this channel.' : 'Only staff can post in this channel now.');
    }

    public function hide(Request $request, ChatPost $post): RedirectResponse
    {
        $thread = $post->thread;
        abort_unless($request->user()->can('chat.manage') || ($post->user_id === $request->user()->id && $this->chat->canView($request->user(), $thread)), 403);
        $post->update(['hidden_at' => now(), 'hidden_by' => $request->user()->id]);

        return back()->with('status', 'Message removed.');
    }

    public function nudgeSettings(Request $request, CurrentSchool $current): RedirectResponse
    {
        abort_unless($request->user()->can('chat.manage'), 403);
        $data = $request->validate(['nudge_after_minutes' => ['required', 'integer', Rule::in([0, 30, 60, 120, 240, 1440])]]);
        $current->get()->putSettings(['chat' => ['nudge_after_minutes' => (int) $data['nudge_after_minutes']]]);

        return back()->with('status', 'Reminder setting saved.');
    }
}
