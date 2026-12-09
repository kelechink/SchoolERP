<x-guest-layout>
    <div class="space-y-3 text-center">
        @if ($payment->isSuccessful())
            <h1 class="text-lg font-semibold">Payment received</h1>
            <p class="rounded-md bg-green-50 p-3 text-green-800" role="status">{{ \App\Support\Money::format($payment->amount_kobo) }} for {{ $payment->student->first_name }} {{ $payment->student->last_name }}. Receipt {{ $payment->receipt_no }}.</p>
            <p class="text-sm text-gray-600">The school has been notified. You will also get a receipt on WhatsApp or SMS.</p>
        @else
            <h1 class="text-lg font-semibold">Payment not confirmed yet</h1>
            <p class="rounded-md bg-amber-50 p-3 text-amber-800">We have not received confirmation from Paystack. If you were debited, it will show within a few minutes and you will get a receipt. Please do not pay again.</p>
        @endif
    </div>
</x-guest-layout>
