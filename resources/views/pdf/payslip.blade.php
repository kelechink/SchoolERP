@php($m = fn ($k) => \App\Support\Money::format($k))
<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf._money-doc-head')</head><body>
<h2>PAYSLIP · {{ strtoupper($slip->run->label()) }}</h2>
<p>{{ $slip->staff->fullName() }} · {{ $slip->staff->staff_no }}{{ $slip->staff->job_title ? ' · '.$slip->staff->job_title : '' }}{{ $slip->staff->department ? ' · '.$slip->staff->department->name : '' }}</p>
<table class="lines">
    <tr><th>Earnings</th><th class="r">Amount</th></tr>
    <tr><td>Basic salary</td><td class="r">{{ $m($slip->basic_kobo) }}</td></tr>
    @foreach ($slip->allowances ?? [] as $a)<tr><td>{{ $a['name'] }}</td><td class="r">{{ $m($a['kobo']) }}</td></tr>@endforeach
    <tr><th>Gross pay</th><th class="r">{{ $m($slip->gross_kobo) }}</th></tr>
</table>
<br>
<table class="lines">
    <tr><th>Deductions</th><th class="r">Amount</th></tr>
    @forelse ($slip->deductions ?? [] as $d)<tr><td>{{ $d['name'] }}</td><td class="r">{{ $m($d['kobo']) }}</td></tr>@empty<tr><td colspan="2">None</td></tr>@endforelse
    <tr><th>Total deductions</th><th class="r">{{ $m($slip->deductions_kobo) }}</th></tr>
</table>
<p class="big">Net pay: {{ $m($slip->net_kobo) }}</p>
<p class="muted">Days late: {{ $slip->days_late }} · Unexplained absences: {{ $slip->days_absent }}.
@if ($slip->run->status !== 'paid') <strong>DRAFT: not yet {{ $slip->run->status === 'approved' ? 'paid' : 'approved' }}.</strong>@endif
Produced by FigureEdu.</p>
</body></html>
