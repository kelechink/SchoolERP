<?php

namespace App\Services\Messaging\Channels;

use App\Models\WhatsAppAccount;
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
 * inbox) go as plain session text: see withOptions(). A school that has
 * connected its own WhatsApp Business number sends everything from it, with
 * its own token and template: see withAccount().
 */
class WhatsAppCloudChannel implements MessageChannel
{
    private bool $session = false;

    private ?string $phoneNumberId = null;

    /** A school's own number: its token, number and template replace the platform's. */
    private ?array $account = null;

    /** A copy that sends plain session text and/or from another business number. */
    public function withOptions(bool $session = false, ?string $phoneNumberId = null): self
    {
        $copy = clone $this;
        $copy->session = $session;
        $copy->phoneNumberId = $phoneNumberId;

        return $copy;
    }

    /** A copy that sends from a school's own WhatsApp Business number. */
    public function withAccount(WhatsAppAccount $account): self
    {
        $copy = clone $this;
        $copy->account = ['token' => $account->access_token, 'phone_number_id' => $account->phone_number_id,
            'template' => $account->template, 'language' => $account->template_language ?: 'en'];

        return $copy;
    }

    public function send(string $to, string $body): string
    {
        $cfg = config('services.whatsapp');
        if ($this->account) {
            $cfg = array_replace($cfg, $this->account);
        } else {
            $cfg['phone_number_id'] = $this->phoneNumberId ?: ($cfg['phone_number_id'] ?? null);
        }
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
