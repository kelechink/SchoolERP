<?php

namespace App\Services\Messaging;

use App\Models\WhatsAppAccount;
use App\Services\Messaging\Channels\WhatsAppCloudChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connects a school's own WhatsApp Business number: checks the number and
 * token with Meta, checks the message template is approved, and sends a test.
 * A number goes live only after a successful check.
 */
class WhatsAppConnector
{
    private function url(string $path): string
    {
        return rtrim((string) config('services.whatsapp.url'), '/').'/'.ltrim($path, '/');
    }

    /** @return array{ok: bool, message: string} */
    public function check(WhatsAppAccount $account): array
    {
        $account->checked_at = now();
        try {
            $number = Http::withToken($account->access_token)->timeout(15)
                ->get($this->url($account->phone_number_id), ['fields' => 'display_phone_number,verified_name,quality_rating']);
            if (! $number->successful()) {
                return $this->fail($account, 'Meta did not accept the number ID or token: '.($number->json('error.message') ?? 'HTTP '.$number->status()));
            }
            $account->fill([
                'display_phone' => $number->json('display_phone_number'),
                'verified_name' => $number->json('verified_name'),
                'quality_rating' => $number->json('quality_rating'),
            ]);

            if ($account->template && $account->business_account_id) {
                $tpl = Http::withToken($account->access_token)->timeout(15)
                    ->get($this->url($account->business_account_id.'/message_templates'), ['name' => $account->template]);
                $match = collect($tpl->json('data') ?? [])->firstWhere('name', $account->template);
                if (! $tpl->successful() || ! $match) {
                    return $this->fail($account, "The template \"{$account->template}\" was not found on this WhatsApp Business account.");
                }
                if (($match['status'] ?? '') !== 'APPROVED') {
                    return $this->fail($account, "The template \"{$account->template}\" is {$match['status']} at Meta. It must be APPROVED before the school can start conversations.");
                }
            }
        } catch (ConnectionException $e) {
            return $this->fail($account, 'Could not reach Meta. Check the internet connection and try again.');
        }

        $account->fill(['status' => 'connected', 'last_error' => null, 'connected_at' => $account->connected_at ?? now()])->save();

        return ['ok' => true, 'message' => 'Connected: messages now go out from '.($account->display_phone ?: 'your number').($account->verified_name ? " ({$account->verified_name})" : '').'.'];
    }

    private function fail(WhatsAppAccount $account, string $error): array
    {
        $account->fill(['status' => 'failed', 'last_error' => mb_substr($error, 0, 250)])->save();

        return ['ok' => false, 'message' => $error];
    }

    /** Sends a test message straight away (not queued) from the school's number. */
    public function sendTest(WhatsAppAccount $account, string $to, string $schoolName): string
    {
        $channel = (new WhatsAppCloudChannel)->withAccount($account);
        try {
            return $channel->send($to, "This is a test message from {$schoolName} on FigureEdu. Your WhatsApp number is connected.");
        } catch (RuntimeException $e) {
            $account->update(['last_error' => mb_substr($e->getMessage(), 0, 250)]);
            throw $e;
        }
    }
}
