<?php

namespace App\Http\Controllers;

use App\Models\PlatformInvoice;
use App\Services\Payments\Paystack;
use App\Services\Platform\PlatformBilling;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The school's own FigureEdu invoices, payable by Paystack even in read-only mode. */
class BillingController extends Controller
{
    private function invoice(CurrentSchool $current, string $ulid): PlatformInvoice
    {
        return PlatformInvoice::where(['ulid' => $ulid, 'school_id' => $current->id()])->firstOrFail();
    }

    public function index(CurrentSchool $current, PlatformBilling $billing): View
    {
        $school = $current->get();

        return view('billing.index', [
            'school' => $school,
            'invoices' => PlatformInvoice::where('school_id', $school->id)->latest('id')->get(),
            'quote' => $billing->quote($school),
        ]);
    }

    public function pay(Request $request, string $platformInvoice, CurrentSchool $current, Paystack $paystack): RedirectResponse
    {
        $invoice = $this->invoice($current, $platformInvoice);
        abort_unless($invoice->status === 'unpaid', 422, 'This invoice is not open.');
        $reference = 'FEPI-'.Str::upper(Str::ulid());
        $invoice->update(['payment_reference' => $reference]);

        try {
            $init = $paystack->initialize($request->user()->email ?: $current->get()->email, $invoice->amount_kobo, $reference,
                route('billing.callback'), ['platform_invoice' => $invoice->number]);
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('error', 'Online payment is not available right now. Please try again shortly, or pay by transfer and tell Figuraid support.');
        }

        return redirect()->away($init['authorization_url']);
    }

    public function callback(Request $request, CurrentSchool $current, Paystack $paystack, PlatformBilling $billing): RedirectResponse
    {
        $reference = (string) $request->query('reference');
        $invoice = PlatformInvoice::where(['payment_reference' => $reference, 'school_id' => $current->id()])->first();
        if (! $invoice) {
            return redirect()->route('billing.index')->with('error', 'We could not find that payment.');
        }
        try {
            $data = $paystack->verify($reference);
        } catch (\RuntimeException $e) {
            return redirect()->route('billing.index')->with('error', 'We could not confirm the payment yet. It will show here once Paystack confirms it.');
        }
        if (($data['status'] ?? null) === 'success' && (int) ($data['amount'] ?? 0) >= $invoice->amount_kobo) {
            $billing->markPaid($invoice, $reference);

            return redirect()->route('billing.index')->with('status', 'Thank you. Invoice '.$invoice->number.' is paid.');
        }

        return redirect()->route('billing.index')->with('error', 'The payment was not completed.');
    }
}
