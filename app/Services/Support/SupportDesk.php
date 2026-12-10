<?php

namespace App\Services\Support;

use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The school's support room with Figuraid: tickets, their threads, and on-call alerts. */
class SupportDesk
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current, private SupportFirstLine $firstLine) {}

    public function open(User $user, array $data, ?UploadedFile $file = null): SupportTicket
    {
        $priority = in_array($data['category'], SupportTicket::URGENT_CATEGORIES, true) ? 'urgent' : ($data['priority'] ?? 'normal');

        $ticket = DB::transaction(function () use ($user, $data, $priority, $file) {
            $ticket = SupportTicket::create(['raised_by' => $user->id, 'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $priority]);
            $this->post($ticket, $user, $data['body'], false, $file);

            return $ticket;
        });

        if ($priority === 'urgent' && ($phone = config('figureedu.support.oncall_phone'))) {
            $school = $this->current->get();
            $this->messenger->send($phone, "URGENT support: {$school->name}. {$ticket->subject} (raised by {$user->name}).", 'support_alert', ['channel' => 'sms']);
        }

        if (SupportFirstLine::outOfHours()) {
            $this->post($ticket, null, $this->firstLine->answer($ticket, $data['body']), true, null, isAi: true);
        }

        return $ticket;
    }

    public function post(SupportTicket $ticket, ?User $user, string $body, bool $fromFiguraid, ?UploadedFile $file = null, bool $isAi = false): SupportMessage
    {
        $message = new SupportMessage(['user_id' => $user?->id, 'from_figuraid' => $fromFiguraid, 'body' => $body, 'is_ai' => $isAi]);
        $message->support_ticket_id = $ticket->id;
        $message->school_id = $ticket->school_id;
        if ($file) {
            $message->attachment_path = $file->store('schools/'.$ticket->school_id.'/support', 'local');
            $message->attachment_name = $file->getClientOriginalName();
        }
        $message->save();

        if ($isAi) {
            return $message; // still waiting for a person at Figuraid
        }

        $changes = ['status' => $fromFiguraid ? 'waiting' : 'open'];
        if ($fromFiguraid && ! $ticket->first_response_at) {
            $changes['first_response_at'] = now();
        }
        if (! $fromFiguraid && $ticket->status === 'resolved') {
            $changes['resolved_at'] = null; // reopened by the school
        }
        $ticket->update($changes);

        return $message;
    }

    public function resolve(SupportTicket $ticket): void
    {
        $ticket->update(['status' => 'resolved', 'resolved_at' => now()]);
    }
}
