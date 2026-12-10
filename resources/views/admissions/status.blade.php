@php($a = $application)
@php($steps = ['Applied', 'Form fee', 'Assessment', 'Decision', 'Admitted'])
@php($reached = match ($a->status) { 'pending_fee' => 1, 'new' => 2, 'test_scheduled' => 3, 'offered', 'rejected' => 4, 'admitted' => 5, default => 1 })
<x-guest-layout>
    <x-slot name="title">Application {{ $a->number }}</x-slot>
    <x-slot name="width">sm:max-w-xl</x-slot>
    <h1 class="text-lg font-semibold">{{ $a->fullName() }}</h1>
    <p class="text-sm text-gray-600">Application {{ $a->number }} · {{ $a->schoolClass->name }} · received {{ $a->created_at->format('j M Y') }}</p>
    <x-flash />
    <ol class="mt-4 flex flex-wrap gap-2 text-xs" aria-label="Progress">
        @foreach ($steps as $i => $s)
            <li class="rounded-full px-2.5 py-1 {{ $i < $reached ? 'bg-indigo-700 text-white' : 'bg-gray-100 text-gray-600' }}">{{ $s }}</li>
        @endforeach
    </ol>
    <div class="mt-4 space-y-3 text-sm">
        @switch($a->status)
            @case('pending_fee')
                <p>The form fee of <strong>{{ \App\Support\Money::format($a->fee_kobo) }}</strong> is due before the school reviews the application.</p>
                @if ($online)
                    <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('apply.pay', ['application' => $a]) }}">@csrf<x-primary-button class="w-full justify-center">Pay {{ \App\Support\Money::format($a->fee_kobo) }} with card, transfer or USSD</x-primary-button></form>
                @endif
                <p class="text-gray-600">You can also pay at the school's bursary. Quote {{ $a->number }}.</p>
                @break
            @case('new')
                <p>The school is reviewing the application. You will get a message on {{ \App\Support\Phone::local($a->parent_phone) }} when an assessment date is set.</p>
                @break
            @case('test_scheduled')
                <p class="rounded-md bg-sky-50 p-3 text-sky-900">Entrance assessment: <strong>{{ $a->test_at->timezone(config('figureedu.timezone'))->format('l j F Y, g:ia') }}</strong> at {{ $a->test_venue }}.</p>
                <p class="text-gray-600">Please arrive 15 minutes early with a pencil and eraser.</p>
                @break
            @case('offered')
                <p class="rounded-md bg-green-50 p-3 text-green-900">Congratulations! {{ $a->first_name }} has been offered a place in <strong>{{ $a->offerArm->label() }}</strong>.@if ($a->offer_expires_on) Please accept by {{ $a->offer_expires_on->format('j F Y') }}.@endif</p>
                <a class="text-indigo-700 underline" href="{{ \Illuminate\Support\Facades\URL::signedRoute('apply.offer', ['application' => $a]) }}" target="_blank">Read the offer letter (PDF)</a>
                @if ($a->accepted_at)
                    <p class="text-gray-700">You accepted on {{ $a->accepted_at->format('j M Y') }}. The school will confirm the admission and send the first invoice.</p>
                @else
                    <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('apply.accept', ['application' => $a]) }}">@csrf<x-primary-button class="w-full justify-center">Accept the offer</x-primary-button></form>
                @endif
                @break
            @case('admitted')
                <p class="rounded-md bg-green-50 p-3 text-green-900">{{ $a->first_name }} is now a student. Sign in to the parent portal with {{ \App\Support\Phone::local($a->parent_phone) }} to see fees and results.</p>
                <x-button-link :href="route('portal.login')">Parent sign in</x-button-link>
                @break
            @case('rejected')
                <p>Thank you for applying. We are sorry the school cannot offer {{ $a->first_name }} a place this time.</p>
                @break
            @default
                <p>This application was withdrawn.</p>
        @endswitch
    </div>
    <p class="mt-6 text-xs text-gray-500">Questions? Call {{ \App\Support\Phone::local($currentSchool->phone) }}.</p>
</x-guest-layout>
