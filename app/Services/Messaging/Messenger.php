<?php

namespace App\Services\Messaging;

use App\Jobs\SendMessage;
use App\Models\AiAssistant;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\MessageOptOut;
use App\Models\Student;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;

/**
 * Every outgoing parent message goes through here: it is logged, skipped if
 * the number replied STOP (except login codes), held until morning during
 * the school's quiet hours (except urgent kinds), then sent on the queue by
 * WhatsApp with SMS as the fallback.
 */
class Messenger
{
    public const URGENT = ['otp', 'support_alert', 'safeguarding'];

    public function __construct(private CurrentSchool $current) {}

    public function send(string $to, string $body, string $kind, array $context = []): Message
    {
        $school = $this->current->get();
        $to = Phone::normalize($to) ?? $to;
        // A reply to a conversation the parent started is not blocked by STOP.
        $optedOut = ! in_array($kind, self::URGENT, true) && ! ($context['in_reply'] ?? false) && MessageOptOut::where('phone', $to)->exists();
        $assistantOff = in_array($kind, AiAssistant::KINDS, true) && ! AiAssistant::where('enabled', true)->exists();

        $message = Message::create([
            'channel' => $context['channel'] ?? $school->setting('messaging_channel'),
            'to' => $to,
            'guardian_id' => $context['guardian_id'] ?? null,
            'student_id' => $context['student_id'] ?? null,
            'broadcast_id' => $context['broadcast_id'] ?? null,
            'kind' => $kind,
            'body' => $body,
            'status' => $optedOut || $assistantOff ? 'skipped' : 'queued',
            'error' => $optedOut ? 'Opted out (STOP)' : ($assistantOff ? 'Assistant is turned off' : null),
            // Time-critical alerts (a bus at the stop) go now but still respect STOP.
            'send_after' => in_array($kind, self::URGENT, true) || ($context['immediate'] ?? false) ? null : $this->afterQuietHours(),
        ]);

        if ($message->status === 'queued') {
            $job = SendMessage::dispatch($school->id, $message->id);
            if ($message->send_after) {
                $job->delay($message->send_after);
            }
        }

        return $message;
    }

    /** One message to each guardian of a student (each phone once). */
    public function toGuardians(Student $student, string $body, string $kind, array $context = []): int
    {
        $sent = 0;
        foreach ($student->guardians()->get()->unique('phone') as $guardian) {
            /** @var Guardian $guardian */
            $this->send($guardian->phone, $body, $kind, $context + ['guardian_id' => $guardian->id, 'student_id' => $student->id]);
            $sent++;
        }

        return $sent;
    }

    /** Null if now is outside quiet hours, else the time they end (school time). */
    public function afterQuietHours(?Carbon $now = null): ?Carbon
    {
        $tz = config('figureedu.timezone');
        $now = ($now ?? now())->copy()->setTimezone($tz);
        $quiet = $this->current->get()->setting('quiet_hours');
        [$sh, $sm] = array_map('intval', explode(':', $quiet['start']));
        [$eh, $em] = array_map('intval', explode(':', $quiet['end']));
        $start = $now->copy()->setTime($sh, $sm);
        $end = $now->copy()->setTime($eh, $em);

        if ($start->lessThan($end)) { // e.g. 13:00–15:00
            return $now->between($start, $end) ? $end->utc() : null;
        }
        if ($now->greaterThanOrEqualTo($start)) { // overnight, before midnight
            return $end->addDay()->utc();
        }
        if ($now->lessThan($end)) { // overnight, after midnight
            return $end->utc();
        }

        return null;
    }
}
