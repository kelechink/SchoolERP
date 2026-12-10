<x-guest-layout>
    <div x-data="{ recovery: false }">
        <h1 class="text-base font-semibold text-gray-900">Enter your code</h1>
        <p class="mt-1 text-sm text-gray-600" x-show="! recovery">Open your authenticator app and type the 6-digit code for this account.</p>
        <p class="mt-1 text-sm text-gray-600" x-show="recovery" x-cloak>Type one of the recovery codes you saved when you turned on two-step sign-in. Each works once.</p>

        <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-4 space-y-4">
            @csrf
            <div>
                <x-input-label for="code" x-text="recovery ? 'Recovery code' : 'Code'" value="Code" />
                <x-text-input id="code" name="code" class="mt-1 block w-full font-mono tracking-widest" autofocus required autocomplete="one-time-code" ::inputmode="recovery ? 'text' : 'numeric'" />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-600"><input type="checkbox" name="trust" value="1" class="rounded border-gray-300 text-indigo-600"> Don't ask again on this device for 30 days</label>
            <div class="flex items-center justify-between">
                <button type="button" class="text-sm text-indigo-700 hover:underline" @click="recovery = ! recovery" x-text="recovery ? 'Use the app instead' : 'Lost your phone? Use a recovery code'"></button>
                <x-primary-button>Sign in</x-primary-button>
            </div>
        </form>
        <p class="mt-6 text-xs text-gray-500">No phone and no recovery codes? Ask your school administrator to reset two-step sign-in for you.</p>
    </div>
</x-guest-layout>
