<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\DedicatedAccount;
use App\Models\Payment;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\StoreOrder;
use App\Models\WebhookEvent;
use App\Services\Admissions\Admissions;
use App\Services\Fees\PaymentRecorder;
use App\Services\Inventory\SchoolStore;
use App\Services\Payments\Paystack;
use App\Services\Platform\PlatformBilling;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/paystack on the platform domain. Signed with the secret
 * key (HMAC SHA-512 of the raw body). Each event is stored once by its
 * event + reference, and payment confirmation is idempotent on the
 * reference too, so a repeated delivery never creates a second payment.
 */
class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current, PaymentRecorder $recorder, PlatformBilling $billing): JsonResponse
    {
        $raw = $request->getContent();
        abort_unless(Paystack::validSignature($raw, $request->header('x-paystack-signature')), 401);

        $payload = json_decode($raw, true) ?: [];
        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? [];
        $reference = (string) ($data['reference'] ?? $data['id'] ?? '');

        try {
            $log = WebhookEvent::create([
                'provider' => 'paystack', 'event' => substr($event, 0, 50),
                'event_key' => 'paystack:'.$event.':'.$reference, 'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['status' => 'duplicate']);
        }

        if ($event !== 'charge.success' || ($data['status'] ?? null) !== 'success' || $reference === '') {
            $log->update(['outcome' => 'ignored']);

            return response()->json(['status' => 'ignored']);
        }

        // A school paying its FigureEdu invoice.
        if ($platformInvoice = PlatformInvoice::where('payment_reference', $reference)->first()) {
            if ((int) ($data['amount'] ?? 0) >= $platformInvoice->amount_kobo) {
                $billing->markPaid($platformInvoice, $reference);
            }
            $log->update(['outcome' => 'platform_invoice', 'school_id' => $platformInvoice->school_id]);

            return response()->json(['status' => 'ok']);
        }

        // A parent paying for a school store order.
        if ($storeOrder = StoreOrder::withoutGlobalScope(SchoolScope::class)->where('reference', $reference)->first()) {
            $current->run(School::findOrFail($storeOrder->school_id), fn () => app(SchoolStore::class)->confirmOnline($reference, (int) $data['amount'], $data));
            $log->update(['outcome' => 'store_order', 'school_id' => $storeOrder->school_id]);

            return response()->json(['status' => 'ok']);
        }

        // A parent paying an admission form fee.
        if ($application = Application::withoutGlobalScope(SchoolScope::class)->where('fee_reference', $reference)->first()) {
            $current->run(School::findOrFail($application->school_id), function () use ($application, $data) {
                if ((int) ($data['amount'] ?? 0) >= $application->fee_kobo) {
                    app(Admissions::class)->feePaid($application, 'paystack');
                }
            });
            $log->update(['outcome' => 'application_fee', 'school_id' => $application->school_id]);

            return response()->json(['status' => 'ok']);
        }

        // Find the school: our own initiated payment, or a student's dedicated account.
        $payment = Payment::withoutGlobalScope(SchoolScope::class)->where('reference', $reference)->first();
        $account = $payment ? null : DedicatedAccount::withoutGlobalScope(SchoolScope::class)
            ->where('customer_code', $data['customer']['customer_code'] ?? '')->first();
        $schoolId = $payment?->school_id ?? $account?->school_id;

        if (! $schoolId) {
            $log->update(['outcome' => 'unmatched']);

            return response()->json(['status' => 'unmatched']);
        }

        $current->run(School::findOrFail($schoolId), function () use ($recorder, $reference, $data, $account) {
            $recorder->confirmOnline($reference, (int) $data['amount'], $data, $account?->student, $account ? 'dedicated_account' : 'paystack');
        });

        $log->update(['outcome' => 'confirmed', 'school_id' => $schoolId]);

        return response()->json(['status' => 'ok']);
    }
}
