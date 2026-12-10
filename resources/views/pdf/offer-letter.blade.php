<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf._money-doc-head')</head><body>
@php($a = $application)
<p style="text-align:right">{{ ($a->decided_at ?? now())->format('j F Y') }}</p>
<p>{{ $a->parent_name }}<br>{{ $a->address }}</p>
<p>Dear {{ $a->parent_name }},</p>
<h2>OFFER OF ADMISSION: {{ strtoupper($a->fullName()) }}</h2>
<p>We are pleased to offer {{ $a->first_name }} a place in <strong>{{ $a->offerArm->label() }}</strong> at {{ $school->name }}, following the application {{ $a->number }} @if ($a->test_at) and the entrance assessment on {{ $a->test_at->format('j F Y') }}@endif.</p>
@if ($a->decision_note)<p>{{ $a->decision_note }}</p>@endif
<p>To take up the offer, please accept it on the application page @if ($a->offer_expires_on) by <strong>{{ $a->offer_expires_on->format('j F Y') }}</strong>@endif. Once the school confirms the admission you will receive {{ $a->first_name }}'s admission number, the first term's invoice and a sign-in to the parent portal.</p>
<p>We look forward to welcoming {{ $a->first_name }} to the school.</p>
<br><p>Yours faithfully,</p><br>
<p>{{ $a->decider?->name ?? 'The Principal' }}<br>for {{ $school->name }}</p>
</body></html>
