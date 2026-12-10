<x-guest-layout>
    <x-slot name="title">CBT</x-slot>
    <h1 class="text-lg font-semibold">Computer-based test</h1>
    <p class="mt-1 text-sm text-gray-600">Enter your admission number and the PIN on your slip. For weekly practice, use your practice PIN.</p>
    <form method="POST" action="{{ route('cbt.sit.sign-in') }}" class="mt-4 space-y-3">@csrf
        <x-field name="admission_no" label="Admission number" required autofocus autocomplete="off" autocapitalize="characters" />
        <x-field name="pin" label="PIN" inputmode="numeric" required autocomplete="off" />
        <x-primary-button class="w-full justify-center">Continue</x-primary-button>
    </form>
</x-guest-layout>
