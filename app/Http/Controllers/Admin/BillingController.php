<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformInvoice;
use App\Services\Platform\PlatformBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Term invoices to schools: generate, record transfers, void, and see what is overdue. */
class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $invoices = PlatformInvoice::with('school')
            ->when($request->string('status')->value(), fn ($q, $s) => $s === 'overdue' ? $q->where('status', 'unpaid')->whereDate('due_on', '<', today()) : $q->where('status', $s))
            ->latest('id')->paginate(30)->withQueryString();

        return view('admin.billing.index', [
            'invoices' => $invoices,
            'unpaidKobo' => (int) PlatformInvoice::where('status', 'unpaid')->sum('amount_kobo'),
            'overdueCount' => PlatformInvoice::where('status', 'unpaid')->whereDate('due_on', '<', today())->count(),
        ]);
    }

    public function generate(Request $request, PlatformBilling $billing): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'string', 'max:60'], 'due_on' => ['required', 'date', 'after_or_equal:today']]);
        $n = $billing->generate($data['period'], Carbon::parse($data['due_on']));

        return back()->with('status', "{$n} invoices raised for {$data['period']}.");
    }

    public function markPaid(Request $request, PlatformInvoice $invoice, PlatformBilling $billing): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']]);
        abort_unless($invoice->status === 'unpaid', 422);
        $billing->markPaid($invoice, $data['reference']);

        return back()->with('status', $invoice->number.' marked paid.');
    }

    public function void(PlatformInvoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'unpaid', 422);
        $invoice->update(['status' => 'void']);
        activity()->performedOn($invoice->school)->event('platform_invoice_void')->log('Platform invoice '.$invoice->number.' voided');

        return back()->with('status', $invoice->number.' voided.');
    }
}
