<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Fees\Balance;
use App\Services\Fees\PaymentRecorder;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $payments = Payment::with(['student', 'recorder'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')), fn ($q) => $q->whereIn('status', ['successful', 'pending_approval', 'rejected']))
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->string('method')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_at', '<=', $request->date('to')))
            ->latest('paid_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('fees.payments', [
            'payments' => $payments,
            'pendingCount' => Payment::where('status', 'pending_approval')->count(),
            'methods' => Payment::METHODS,
        ]);
    }

    public function store(Request $request, Student $student, PaymentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^[0-9,]+(\.[0-9]{1,2})?$/'],
            'method' => ['required', Rule::in(Payment::MANUAL_METHODS)],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'payer_name' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'invoice' => ['nullable', 'string'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);
        $amount = Money::toKobo($data['amount']);
        if ($amount <= 0) {
            return back()->withErrors(['amount' => 'Enter an amount.']);
        }
        $invoiceId = ($data['invoice'] ?? null) ? Invoice::where(['ulid' => $data['invoice'], 'student_id' => $student->id])->value('id') : null;

        $payment = $recorder->recordManual($request->user(), $student, [
            'amount_kobo' => $amount, 'method' => $data['method'], 'paid_at' => $data['paid_at'],
            'payer_name' => $data['payer_name'] ?? null, 'note' => $data['note'] ?? null, 'invoice_id' => $invoiceId,
        ], $request->file('evidence'));

        return back()->with('status', $payment->isSuccessful()
            ? 'Payment recorded. Receipt '.$payment->receipt_no.'.'
            : 'Payment recorded and waiting for approval by someone else.');
    }

    public function approve(Request $request, Payment $payment, PaymentRecorder $recorder): RedirectResponse
    {
        $recorder->approve($request->user(), $payment);

        return back()->with('status', 'Payment approved. Receipt '.$payment->refresh()->receipt_no.'.');
    }

    public function reject(Request $request, Payment $payment, PaymentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $recorder->reject($request->user(), $payment, $data['reason']);

        return back()->with('status', 'Payment rejected.');
    }

    public function receipt(Payment $payment): Response
    {
        abort_unless($payment->isSuccessful(), 404);
        $payment->load(['student', 'allocations.line.invoice', 'recorder']);

        return Pdf::loadView('pdf.receipt', [
            'payment' => $payment,
            'school' => app(CurrentSchool::class)->get(),
            'balance' => Balance::forStudent($payment->student_id),
        ])->setPaper('a5')->stream(str($payment->receipt_no)->slug().'.pdf');
    }

    public function evidence(Payment $payment): Response
    {
        abort_unless($payment->evidence_path && Storage::disk('local')->exists($payment->evidence_path), 404);

        return Storage::disk('local')->response($payment->evidence_path);
    }
}
