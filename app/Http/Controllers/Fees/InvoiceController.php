<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Instalment;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Services\Fees\InvoiceGenerator;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->filled('term') ? Term::where('ulid', $request->string('term'))->firstOrFail() : Term::current();
        abort_if($term === null, 404, 'No current term.');

        $invoices = Invoice::with(['student', 'lines'])
            ->where('term_id', $term->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('class'), fn ($q) => $q->whereHas('student.enrollments', fn ($e) => $e
                ->where('academic_session_id', $term->academic_session_id)
                ->whereHas('classArm', fn ($a) => $a->where('school_class_id', $request->integer('class')))))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$request->string('q').'%')
                ->orWhereHas('student', fn ($s) => $s->search((string) $request->string('q')))))
            ->orderBy('number')
            ->paginate(50)->withQueryString();

        return view('fees.invoices', [
            'term' => $term,
            'terms' => Term::with('academicSession')->orderByDesc('starts_on')->get(),
            'classes' => SchoolClass::orderBy('level')->get(),
            'invoices' => $invoices,
        ]);
    }

    public function generate(Request $request, InvoiceGenerator $generator): RedirectResponse
    {
        $data = $request->validate([
            'term' => ['required', 'string'],
            'class' => ['nullable', Rule::exists('school_classes', 'id')->where('school_id', $request->user()->school_id)],
            'due_on' => ['nullable', 'date'],
        ]);
        $term = Term::where('ulid', $data['term'])->firstOrFail();

        $count = $generator->generate($term, $data['class'] ?? null, $request->user(), $data['due_on'] ?? null);
        activity()->event('generated')->withProperties(['term' => $term->name, 'count' => $count])->log('Invoices generated');

        return back()->with('status', $count ? "{$count} invoice(s) created." : 'Every student already has an invoice for this term.');
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['lines', 'student.guardians', 'term.academicSession', 'instalments', 'payments' => fn ($q) => $q->latest()]);

        return view('fees.invoice', [
            'invoice' => $invoice,
            'payLink' => $invoice->status === 'open' ? PayController::link($invoice) : null,
            'allocations' => PaymentAllocation::with('payment')->whereIn('invoice_line_id', $invoice->lines->pluck('id'))->get(),
        ]);
    }

    public function pdf(Invoice $invoice): Response
    {
        $invoice->load(['lines', 'student', 'term.academicSession', 'instalments']);

        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice, 'school' => app(CurrentSchool::class)->get()])
            ->setPaper('a4')->stream(str($invoice->number)->slug().'.pdf');
    }

    /** Instalment plan: dates and amounts that must add up to the balance. */
    public function instalments(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'open', 422, 'Only open invoices can have a plan.');
        $data = $request->validate([
            'instalments' => ['array', 'max:6'],
            'instalments.*.due_on' => ['required', 'date'],
            'instalments.*.amount' => ['required', 'string'],
        ]);

        $rows = collect($data['instalments'] ?? [])->map(fn ($r) => ['due_on' => $r['due_on'], 'amount_kobo' => Money::toKobo($r['amount'])]);
        $balance = $invoice->load('lines')->balanceKobo();
        if ($rows->isNotEmpty() && $rows->sum('amount_kobo') !== $balance) {
            return back()->withErrors(['instalments' => 'Instalments must add up to the balance of '.Money::format($balance).'.']);
        }

        DB::transaction(function () use ($invoice, $rows) {
            $invoice->instalments()->delete();
            foreach ($rows->sortBy('due_on') as $row) {
                Instalment::create($row + ['invoice_id' => $invoice->id]);
            }
        });
        activity()->performedOn($invoice)->event('instalments')->log('Instalment plan set');

        return back()->with('status', $rows->isEmpty() ? 'Instalment plan removed.' : 'Instalment plan saved.');
    }

    /** Void an invoice with no payments on it (raised in error): it is removed, logged in full, and can be raised again. */
    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:255']]);
        abort_unless($invoice->status === 'open', 422, 'Only open invoices can be voided.');
        abort_if($invoice->load('lines')->paidKobo() > 0, 422, 'This invoice has payments on it.');

        DB::transaction(function () use ($invoice, $request) {
            // Undo any carry-forward into this invoice.
            Invoice::where('carried_to_invoice_id', $invoice->id)->update(['status' => 'open', 'carried_to_invoice_id' => null]);
            activity()->performedOn($invoice)->event('voided')
                ->withProperties(['reason' => (string) $request->string('reason'), 'number' => $invoice->number, 'lines' => $invoice->lines->map->only(['description', 'amount_kobo', 'discount_kobo'])])
                ->log('Invoice '.$invoice->number.' voided');
            $invoice->delete();
        });

        return redirect()->route('fees.students.show', $invoice->student)->with('status', 'Invoice voided.');
    }
}
