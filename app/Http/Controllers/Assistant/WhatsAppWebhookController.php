<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Jobs\HandleAssistantMessage;
use App\Models\AiAssistant;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\WebhookEvent;
use App\Models\WhatsAppAccount;
use App\Support\Phone;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Meta WhatsApp Cloud API webhook on the platform domain.
 * GET verifies the subscription; POST carries inbound messages and
 * delivery statuses, signed with the app secret (X-Hub-Signature-256).
 * The school is found from the business number the parent wrote to, or,
 * on a shared number, from the parent's phone when it belongs to exactly
 * one school. A school with its own number and Meta app gets its own URL
 * (/webhooks/whatsapp/s/{key}) and verify token, signed with its app secret. Each message id is processed once.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = config('services.whatsapp.verify_token');
        abort_unless($token && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public static function validSignature(string $raw, ?string $header, ?string $secret = null): bool
    {
        $secret ??= config('services.whatsapp.app_secret');
        if (! $secret || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header);
    }

    /** A school's own number, subscribed in the school's own Meta app: its own URL and verify token. */
    private function account(string $key): WhatsAppAccount
    {
        return WhatsAppAccount::withoutGlobalScope(SchoolScope::class)->where('webhook_key', $key)->firstOr(fn () => abort(404));
    }

    public function verifySchool(Request $request, string $key): Response
    {
        $account = $this->account($key);
        abort_unless($request->query('hub_mode') === 'subscribe' && hash_equals($account->verify_token, (string) $request->query('hub_verify_token')), 403);
        $account->forceFill(['webhook_seen_at' => now()])->save();

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receiveSchool(Request $request, string $key): JsonResponse
    {
        $account = $this->account($key);
        $raw = $request->getContent();
        // Signed with the school's app secret when it has its own Meta app, else with the platform's.
        abort_unless(self::validSignature($raw, $request->header('X-Hub-Signature-256'), $account->app_secret ?: null), 401);
        $account->forceFill(['webhook_seen_at' => now()])->save();

        return $this->process(json_decode($raw, true) ?: [], $account);
    }

    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        abort_unless(self::validSignature($raw, $request->header('X-Hub-Signature-256')), 401);

        return $this->process(json_decode($raw, true) ?: []);
    }

    private function process(array $payload, ?WhatsAppAccount $account = null): JsonResponse
    {

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $numberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($account && $numberId !== $account->phone_number_id) {
                    continue; // a school's URL only carries its own number
                }

                foreach ($value['statuses'] ?? [] as $status) {
                    $this->status($status);
                }
                foreach ($value['messages'] ?? [] as $message) {
                    $this->message($numberId, $message);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function message(string $numberId, array $message): void
    {
        $phone = Phone::normalize('+'.ltrim((string) ($message['from'] ?? ''), '+'));
        $text = match ($message['type'] ?? '') {
            'text' => $message['text']['body'] ?? '',
            'button' => $message['button']['text'] ?? '',
            'interactive' => $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? '',
            default => '',
        };
        if (! $phone || trim($text) === '' || ! ($id = $message['id'] ?? null)) {
            return;
        }

        $schoolId = $numberId === '' ? null : WhatsAppAccount::withoutGlobalScope(SchoolScope::class)->where('phone_number_id', $numberId)->value('school_id');
        $schoolId ??= $numberId === '' ? null : AiAssistant::withoutGlobalScope(SchoolScope::class)->where('whatsapp_phone_number_id', $numberId)->value('school_id');
        if (! $schoolId) {
            $schools = Guardian::withoutGlobalScope(SchoolScope::class)->where('phone', $phone)->distinct()->pluck('school_id');
            $schoolId = $schools->count() === 1 ? $schools->first() : null;
        }

        try {
            WebhookEvent::create(['provider' => 'whatsapp', 'event' => 'message', 'event_key' => 'whatsapp:message:'.$id,
                'school_id' => $schoolId, 'outcome' => $schoolId ? 'queued' : 'no_school', 'payload' => ['from' => $phone, 'type' => $message['type'] ?? null]]);
        } catch (UniqueConstraintViolationException) {
            return; // already handled
        }

        if ($schoolId) {
            HandleAssistantMessage::dispatch($schoolId, $phone, $text);
        }
    }

    /** Delivery receipts: mark failures on the send log. */
    private function status(array $status): void
    {
        if (($status['status'] ?? null) === 'failed' && ($id = $status['id'] ?? null)) {
            Message::withoutGlobalScope(SchoolScope::class)->where('provider_id', $id)
                ->update(['status' => 'failed', 'error' => substr((string) ($status['errors'][0]['title'] ?? 'Delivery failed'), 0, 250)]);
        }
    }
}
