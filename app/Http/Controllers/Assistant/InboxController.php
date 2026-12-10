<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Models\AiAssistant;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AssistantSummary;
use App\Models\HandoverTicket;
use App\Models\PaymentPromise;
use App\Models\UnansweredQuestion;
use App\Services\Messaging\Messenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The staff inbox: conversations handed over by the assistant (each in the
 * inbox of the role it was routed to), replies waiting for approval, and
 * the full log of every conversation, tool call and quoted source.
 */
class InboxController extends Controller
{
    /** Roles whose handovers this user sees; managers see every inbox. */
    private function roles(Request $request): ?array
    {
        return $request->user()->can('assistant.manage') ? null : $request->user()->getRoleNames()->all();
    }

    public function index(Request $request): View
    {
        $roles = $this->roles($request);
        $tickets = HandoverTicket::with(['conversation.guardian'])->where('status', 'open')
            ->when($roles !== null, fn ($q) => $q->whereIn('assigned_role', $roles))->oldest()->get();

        return view('assistant.inbox', [
            'assistant' => AiAssistant::forSchool($request->user()->school),
            'tickets' => $tickets,
            'pending' => AiMessage::with('conversation.guardian')->where('status', 'pending_approval')->oldest()->get(),
            'conversations' => AiConversation::with('guardian')->whereNotNull('last_message_at')
                ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('phone', 'like', "%{$term}%")
                    ->orWhereHas('guardian', fn ($g) => $g->where('name', 'like', "%{$term}%"))))
                ->latest('last_message_at')->paginate(25)->withQueryString(),
            'summary' => AssistantSummary::latest('for_date')->first(),
            'gaps' => UnansweredQuestion::where('status', 'open')->count(),
            'promises' => PaymentPromise::with(['guardian', 'student'])->whereIn('status', ['pending', 'reminded'])->orderBy('promised_on')->limit(10)->get(),
        ]);
    }

    public function show(Request $request, AiConversation $conversation): View
    {
        $conversation->update(['staff_read_at' => now()]);
        $conversation->load(['guardian.students', 'tickets.resolver']);

        return view('assistant.conversation', [
            'conversation' => $conversation,
            'messages' => $conversation->messages()->with(['user', 'outbound'])->get(),
            'calls' => $conversation->toolCalls()->get()->groupBy('ai_message_id'),
        ]);
    }

    public function reply(Request $request, AiConversation $conversation, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $message = new AiMessage(['role' => 'staff', 'channel' => $conversation->channel, 'body' => $data['body'], 'user_id' => $request->user()->id]);
        $message->ai_conversation_id = $conversation->id;

        if ($conversation->channel === 'whatsapp' && $conversation->phone) {
            $sent = $messenger->send($conversation->phone, $data['body'].' – '.$request->user()->name.', '.$request->user()->school->name,
                'staff_reply', ['guardian_id' => $conversation->guardian_id, 'in_reply' => true, 'channel' => 'whatsapp']);
            $message->message_id = $sent->id;
            $message->status = $sent->status === 'queued' ? 'queued' : 'skipped';
        }
        $message->save();
        $conversation->update(['staff_read_at' => now()]);

        return back()->with('status', 'Reply sent.');
    }

    /** Approve (and optionally edit) a reply the school wants checked before it goes out. */
    public function approve(Request $request, AiMessage $aiMessage, Messenger $messenger): RedirectResponse
    {
        $message = $aiMessage;
        abort_unless($message->status === 'pending_approval', 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000'], 'decision' => ['required', 'in:send,discard']]);
        if ($data['decision'] === 'discard') {
            $message->update(['status' => 'skipped', 'user_id' => $request->user()->id]);

            return back()->with('status', 'Reply discarded.');
        }
        $conversation = $message->conversation;
        $sent = $messenger->send($conversation->phone, $data['body'], 'assistant_reply', ['guardian_id' => $conversation->guardian_id, 'in_reply' => true, 'channel' => 'whatsapp']);
        $message->update(['body' => $data['body'], 'status' => $sent->status === 'queued' ? 'queued' : 'skipped', 'message_id' => $sent->id, 'user_id' => $request->user()->id]);

        return back()->with('status', $sent->status === 'queued' ? 'Reply approved and sent.' : 'Not sent: '.$sent->error);
    }

    /** Close the handover; the assistant answers this parent again. */
    public function resolve(Request $request, HandoverTicket $handover): RedirectResponse
    {
        $ticket = $handover;
        $ticket->update(['status' => 'resolved', 'resolved_by' => $request->user()->id, 'resolved_at' => now()]);
        $ticket->conversation->update(['status' => 'assistant']);

        return back()->with('status', 'Handover closed. The assistant will answer this parent again.');
    }
}
