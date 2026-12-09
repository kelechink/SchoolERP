@php($m = fn ($k) => \App\Support\Money::format($k))
<x-guest-layout>
    <div class="space-y-4">
        <h1 class="text-lg font-semibold">Pay school fees</h1>
        <x-flash />
        <dl class="text-sm grid grid-cols-2 gap-1">
            <dt class="text-gray-500">School</dt><dd>{{ $currentSchool->name }}</dd>
            <dt class="text-gray-500">Student</dt><dd>{{ $invoice->student->first_name }} {{ $invoice->student->last_name }}</dd>
            <dt class="text-gray-500">Invoice</dt><dd>{{ $invoice->number }} ({{ $invoice->term->label() }})</dd>
            <dt class="text-gray-500">Balance</dt><dd class="font-semibold">{{ $m($balance) }}</dd>
        </dl>
        @if ($balance > 0)
            <form method="POST" action="{{ request()->fullUrl() }}" class="space-y-3">
                @csrf
                <x-field name="amount" label="Amount to pay (₦)" :value="\App\Support\Money::naira($balance)" inputmode="decimal" required help="You can pay part of the balance." />
                <x-field name="email" label="Email for your Paystack receipt (optional)" type="email" />
                <x-primary-button class="w-full justify-center">Pay with card, transfer or USSD</x-primary-button>
            </form>
            <p class="text-xs text-gray-500">Payments are processed securely by Paystack. Your school receives the money directly.</p>
        @else
            <p class="rounded-md bg-green-50 p-3 text-green-800">This invoice is fully paid. Thank you.</p>
        @endif
    </div>
</x-guest-layout>
