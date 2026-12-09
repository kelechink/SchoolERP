@php($m = fn ($k) => \App\Support\Money::format($k))
<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf._money-doc-head')</head><body>
<h2>INVOICE {{ $invoice->number }}</h2>
<p>{{ $invoice->student->fullName() }} ({{ $invoice->student->admission_no }})<br>
{{ $invoice->term->label() }} · Issued {{ $invoice->created_at->format('j M Y') }} · Due {{ $invoice->due_on?->format('j M Y') ?? '–' }}</p>
<table class="lines">
    <tr><th>Item</th><th class="r">Amount</th><th class="r">Discount</th><th class="r">Paid</th><th class="r">Balance</th></tr>
    @foreach ($invoice->lines as $l)
        <tr><td>{{ $l->description }}</td><td class="r">{{ $m($l->amount_kobo) }}</td><td class="r">{{ $m($l->discount_kobo) }}</td><td class="r">{{ $m($l->paid_kobo) }}</td><td class="r">{{ $m($l->balanceKobo()) }}</td></tr>
    @endforeach
    <tr><th>Total</th><th class="r">{{ $m($invoice->totalKobo()) }}</th><th class="r">{{ $m($invoice->discountKobo()) }}</th><th class="r">{{ $m($invoice->paidKobo()) }}</th><th class="r">{{ $m($invoice->balanceKobo()) }}</th></tr>
</table>
@if ($invoice->instalments->isNotEmpty())
    <h2>Instalment plan</h2>
    <table class="lines">@foreach ($invoice->instalments as $i)<tr><td>{{ $i->due_on->format('j M Y') }}</td><td class="r">{{ $m($i->amount_kobo) }}</td></tr>@endforeach</table>
@endif
@if ($invoice->status === 'open' && $invoice->balanceKobo() > 0)
    <p>Pay online: {{ \App\Http\Controllers\Fees\PayController::link($invoice) }}</p>
@endif
</body></html>
