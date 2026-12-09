<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin Paystack client. Figuraid's platform account collects; each school
 * has a Paystack subaccount (schools.settings.paystack_subaccount) so funds
 * settle to the school.
 */
class Paystack
{
    private function http(): PendingRequest
    {
        $secret = config('services.paystack.secret');
        if (! $secret) {
            throw new RuntimeException('Paystack is not configured (PAYSTACK_SECRET_KEY).');
        }

        return Http::baseUrl(config('services.paystack.url'))->withToken($secret)->acceptJson()->timeout(20)->retry(2, 500, throw: false);
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $response = $this->http()->{$method}($path, $data);
        $json = $response->json() ?? [];

        if (! $response->successful() || ! ($json['status'] ?? false)) {
            throw new RuntimeException('Paystack: '.($json['message'] ?? 'request failed ('.$response->status().')'));
        }

        return $json['data'] ?? [];
    }

    /** @return array{authorization_url: string, reference: string} */
    public function initialize(string $email, int $amountKobo, string $reference, string $callbackUrl, array $metadata = [], ?string $subaccount = null): array
    {
        return $this->call('post', '/transaction/initialize', array_filter([
            'email' => $email, 'amount' => $amountKobo, 'reference' => $reference, 'callback_url' => $callbackUrl,
            'metadata' => $metadata, 'subaccount' => $subaccount, 'currency' => 'NGN',
        ], fn ($v) => $v !== null));
    }

    public function verify(string $reference): array
    {
        return $this->call('get', '/transaction/verify/'.rawurlencode($reference));
    }

    public function createCustomer(string $email, string $firstName, string $lastName, ?string $phone = null): array
    {
        return $this->call('post', '/customer', array_filter(['email' => $email, 'first_name' => $firstName, 'last_name' => $lastName, 'phone' => $phone]));
    }

    public function createDedicatedAccount(string $customerCode, ?string $subaccount = null): array
    {
        return $this->call('post', '/dedicated_account', array_filter([
            'customer' => $customerCode, 'preferred_bank' => config('services.paystack.dedicated_bank'), 'subaccount' => $subaccount,
        ]));
    }

    public static function validSignature(string $payload, ?string $signature): bool
    {
        $secret = (string) config('services.paystack.secret');

        return $secret !== '' && $signature !== null && hash_equals(hash_hmac('sha512', $payload, $secret), $signature);
    }
}
