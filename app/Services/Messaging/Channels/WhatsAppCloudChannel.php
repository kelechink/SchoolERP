<?php

namespace App\Services\Messaging\Channels;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Meta WhatsApp Cloud API. Messages the school starts must use an approved
 * template: we send one generic utility template with the text as its only
 * body parameter (services.whatsapp.template). Without a template name the
 * text is sent as a plain session message (only delivered inside the
 * 24-hour window after the parent last wrote).
 *
 * Replies in a conversation the parent started (the assistant and staff
 * inbox) go as plain session text, from the school's own number when it has
 * one: see withOptions().
 */
class WhatsAppCloudChannel implements MessageChannel
{
    private bool $session = false;

    private ?string $phoneNumberId = null;

    /** A copy that sends plain session text and/or from another business number. */
    public function withOptions(bool $session = false, ?string $phoneNumberId = null): self
    {
        $copy = clone $this;
        $copy->session = $session;
        $copy->phoneNumberId = $phoneNumberId;

        return $copy;
    }

    public function send(string $to, string $body): string
    {
        $cfg = config('services.whatsapp');
        $cfg['phone_number_id'] = $this->phoneNumberId ?: ($cfg['phone_number_id'] ?? null);
        if (! ($cfg['token'] ?? null) || ! $cfg['phone_number_id']) {
            throw new RuntimeException('WhatsApp is not configured.');
        }

        $payload = ['messaging_product' => 'whatsapp', 'to' => ltrim($to, '+')];
        $payload += $cfg['template'] && ! $this->session
            ? ['type' => 'template', 'template' => ['name' => $cfg['template'], 'language' => ['code' => $cfg['language'] ?? 'en'],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $body]]]]]]
            : ['type' => 'text', 'text' => ['body' => $body, 'preview_url' => true]];

        $response = Http::withToken($cfg['token'])->timeout(15)
            ->post(rtrim($cfg['url'], '/').'/'.$cfg['phone_number_id'].'/messages', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('WhatsApp: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        return (string) $response->json('messages.0.id');
    }
}
