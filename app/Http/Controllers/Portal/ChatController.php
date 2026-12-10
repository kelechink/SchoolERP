<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AiAssistant;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Guardian;
use App\Models\HandoverTicket;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\SchoolAssistant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The assistant as a chat in the parent portal: same assistant, tools and
 * handover rules as on WhatsApp, one conversation per parent across both.
 * Parents can also ask for a person at the school directly.
 */
class ChatController extends Controller
{
    public const QUICK_REPLIES = [
        'What is my child\'s fee balance?',
        'Send me the link to pay fees',
        'Is the latest result out?',
        'How was attendance this week?',
        'When does school resume?',
    ];

    private function conversation(Request $request): AiConversation
    {
        $guardian = Guardian::where('user_id', $request->user()->id)->firstOrFail();

        return AiConversation::forGuardian($guardian, 'portal');
    }

    public function show(Request $request): View
    {
        $conversation = $this->conversation($request);

        return view('portal.chat', [
            'conversation' => $conversation,
            'messages' => AiMessage::where('ai_conversation_id', $conversation->id)->where('status', '!=', 'pending_approval')
                ->latest('id')->limit(50)->get()->reverse(),
            'assistant' => AiAssistant::forSchool($request->user()->school),
            'quickReplies' => self::QUICK_REPLIES,
            'categories' => ['fees' => 'The bursary (fees)', 'academic' => 'Class teacher or principal', 'other' => 'The school office'],
        ]);
    }

    public function send(Request $request, SchoolAssistant $assistant): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $assistant->handle($this->conversation($request), $data['body'], 'portal');

        return redirect()->route('portal.chat');
    }

    /** "Message a person at the school": straight to the right staff inbox. */
    public function human(Request $request, AssistantTools $tools): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:'.implode(',', array_keys(HandoverTicket::CATEGORIES))],
            'body' => ['required', 'string', 'max:1000'],
        ]);
        $conversation = $this->conversation($request);
        AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'parent', 'channel' => 'portal', 'body' => $data['body']]);
        $conversation->update(['last_message_at' => now(), 'channel' => 'portal']);
        $tools->handover($conversation, ['category' => $data['category'], 'summary' => Str::limit($data['body'], 500)], 'parent_request');

        return redirect()->route('portal.chat')->with('status', 'Sent to the school. Staff reply here during school hours.');
    }
}
