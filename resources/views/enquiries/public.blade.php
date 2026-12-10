<x-guest-layout>
    <x-slot name="width">sm:max-w-lg</x-slot>
    <x-slot name="title">Enquire</x-slot>
    @if (session('thanks'))
        <div class="py-6 text-center">
            <p class="text-4xl" aria-hidden="true">🎉</p>
            <h1 class="mt-2 text-lg font-semibold">Thank you</h1>
            <p class="mt-1 text-sm text-gray-600">We have your details and will be in touch shortly. You are welcome to visit {{ $currentSchool->name }} any weekday.</p>
            @if ($currentSchool->hasModule('admissions') && $currentSchool->setting('admissions.open'))
                <a href="{{ route('apply.create') }}" class="mt-4 inline-block text-sm text-indigo-700 underline">Ready to apply? Start the application form</a>
            @endif
        </div>
    @else
        <h1 class="text-lg font-semibold">Interested in {{ $currentSchool->name }}?</h1>
        <p class="mt-1 text-sm text-gray-600">Leave your details and we will get back to you about admissions, fees and a visit.</p>
        <form method="POST" action="{{ route('enquire.store') }}" class="mt-4 space-y-3">@csrf
            <div class="hidden" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
            <x-field name="parent_name" label="Your name" required autocomplete="name" />
            <x-field name="phone" label="Phone (WhatsApp if you have it)" type="tel" required autocomplete="tel" />
            <x-field name="email" label="Email (optional)" type="email" autocomplete="email" />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="child_name" label="Child's name (optional)" />
                <x-select name="school_class_id" label="Class" :options="$classes" placeholder="Not sure yet" />
            </div>
            <x-field name="notes" label="Anything you'd like to ask? (optional)" type="textarea" />
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" class="mt-0.5 rounded border-gray-300" @checked(old('consent'))>
                <span>I agree that {{ $currentSchool->name }} may contact me by WhatsApp, SMS or phone about admission. I can reply STOP at any time.</span></label>
            <x-input-error :messages="$errors->get('consent')" />
            <x-primary-button class="w-full justify-center">Send</x-primary-button>
        </form>
    @endif
</x-guest-layout>
