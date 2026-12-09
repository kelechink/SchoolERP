<x-app-layout>
    <x-slot name="title">New school</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">New school</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <form method="POST" action="{{ route('admin.schools.store') }}" class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @csrf
            <div class="bg-white shadow-sm rounded-lg p-6">
                @include('admin.schools._form')
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-medium text-gray-900">Proprietor</h3>
                <p class="text-sm text-gray-600">They get an email invite to set their password.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input-label for="proprietor_name" value="Full name" />
                        <x-text-input id="proprietor_name" name="proprietor_name" class="mt-1 block w-full" :value="old('proprietor_name')" required />
                        <x-input-error :messages="$errors->get('proprietor_name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="proprietor_email" value="Email" />
                        <x-text-input id="proprietor_email" name="proprietor_email" type="email" class="mt-1 block w-full" :value="old('proprietor_email')" required />
                        <x-input-error :messages="$errors->get('proprietor_email')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="proprietor_phone" value="Phone (WhatsApp)" />
                        <x-text-input id="proprietor_phone" name="proprietor_phone" class="mt-1 block w-full" :value="old('proprietor_phone')" />
                    </div>
                </div>
            </div>

            <x-primary-button>Create school</x-primary-button>
        </form>
    </div>
</x-app-layout>
