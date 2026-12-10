<x-guest-layout>
    <h1 class="text-lg font-semibold mb-1">Parent sign in</h1>
    <p class="text-sm text-gray-600 mb-4">Enter the phone number you gave {{ $currentSchool->name }}. We will send you a code by SMS.</p>
    <form method="POST" action="{{ route('portal.login.send') }}" class="space-y-4">
        @csrf
        <x-field name="phone" label="Phone number" type="tel" inputmode="tel" autocomplete="tel" placeholder="0803 123 4567" required autofocus />
        <x-primary-button class="w-full justify-center">Send code</x-primary-button>
    </form>
    <p class="mt-6 text-sm text-gray-600">Staff? <a class="underline" href="{{ route('login') }}">Sign in with email</a></p>
</x-guest-layout>
