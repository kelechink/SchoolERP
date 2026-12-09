<?php

namespace App\Services\Messaging\Channels;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Termii SMS (Nigerian DND-safe "dnd" route by default). */
class TermiiSmsChannel implements MessageChannel
{
    public function send(string $to, string $body): string
    {
        $cfg = config('services.termii');
        if (! ($cfg['key'] ?? null)) {
            throw new RuntimeException('SMS is not configured.');
        }

        $response = Http::timeout(15)->post(rtrim($cfg['url'], '/').'/api/sms/send', [
            'api_key' => $cfg['key'], 'to' => ltrim($to, '+'), 'from' => $cfg['sender_id'],
            'sms' => $body, 'type' => 'plain', 'channel' => $cfg['route'] ?? 'dnd',
        ]);

        if (! $response->successful() || ! $response->json('message_id')) {
            throw new RuntimeException('SMS: '.($response->json('message') ?? 'HTTP '.$response->status()));
        }

        return (string) $response->json('message_id');
    }
}
