<x-guest-layout>
    <h1 class="text-lg font-semibold mb-1">Enter your code</h1>
    <x-flash />
    <p class="text-sm text-gray-600 my-3">We sent a 6-digit code to {{ $phone }}. It expires in 10 minutes.</p>
    <form method="POST" action="{{ route('portal.verify.check') }}" class="space-y-4">
        @csrf
        <x-field name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus />
        <x-primary-button class="w-full justify-center">Sign in</x-primary-button>
    </form>
    <p class="mt-6 text-sm"><a class="underline" href="{{ route('portal.login') }}">Use a different number or send a new code</a></p>
</x-guest-layout>
