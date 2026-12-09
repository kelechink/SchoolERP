@php($m = fn ($k) => \App\Support\Money::format($k))
<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf._money-doc-head')</head><body>
<h2>RECEIPT {{ $payment->receipt_no }}</h2>
<p>Received from {{ $payment->payer_name ?: 'the parent/guardian of' }} {{ $payment->payer_name ? 'for' : '' }} {{ $payment->student->fullName() }} ({{ $payment->student->admission_no }})</p>
<p class="big">{{ $m($payment->amount_kobo) }}</p>
<p>{{ \App\Models\Payment::METHODS[$payment->method] ?? $payment->method }} · {{ $payment->paid_at?->format('j M Y') }} · Ref {{ $payment->reference }}</p>
@if ($payment->allocations->isNotEmpty())
    <table class="lines">
        <tr><th>Applied to</th><th class="r">Amount</th></tr>
        @foreach ($payment->allocations as $a)<tr><td>{{ $a->line->invoice->number }}: {{ $a->line->description }}</td><td class="r">{{ $m($a->amount_kobo) }}</td></tr>@endforeach
        @if ($payment->unallocated_kobo > 0)<tr><td>Credit kept for the next invoice</td><td class="r">{{ $m($payment->unallocated_kobo) }}</td></tr>@endif
    </table>
@endif
<p>{{ $balance > 0 ? 'Balance still owed: '.$m($balance) : ($balance < 0 ? 'Credit on account: '.$m(-$balance) : 'Fees fully paid. Thank you.') }}</p>
<p class="muted">Recorded by {{ $payment->recorder?->name ?? 'online payment' }}. This receipt was produced by FigureEdu.</p>
</body></html>
