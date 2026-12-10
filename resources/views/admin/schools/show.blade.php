<x-app-layout>
    <x-slot name="title">{{ $school->name }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $school->name }}</h2>
            <a href="{{ route('admin.schools.edit', $school) }}" class="text-sm text-gray-700 underline">Edit</a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <p class="rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>
            @endif

            <dl class="bg-white shadow-sm rounded-lg divide-y divide-gray-100 text-sm">
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Address</dt><dd class="sm:col-span-2">{{ $school->platformHost() }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Plan</dt><dd class="sm:col-span-2">{{ config('figureedu.plans.'.$school->plan.'.name') }}@if ($school->is_founding) · founding school @endif</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Status</dt><dd class="sm:col-span-2">{{ str_replace('_', ' ', $school->status) }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Setup fee</dt><dd class="sm:col-span-2">{{ $school->setup_fee_status }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Contact</dt><dd class="sm:col-span-2">{{ collect([$school->email, $school->phone])->filter()->join(' · ') ?: '—' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Users</dt><dd class="sm:col-span-2">{{ $userCount }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">WhatsApp</dt><dd class="sm:col-span-2">
                    @if ($whatsapp){{ $whatsapp->display_phone ?: $whatsapp->phone_number_id }} (own number, {{ strtolower(\App\Models\WhatsAppAccount::STATUSES[$whatsapp->status] ?? $whatsapp->status) }}){{ $whatsapp->last_error && ! $whatsapp->isLive() ? ' — '.$whatsapp->last_error : '' }}
                    @else Shared FigureEdu number @endif</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Modules</dt><dd class="sm:col-span-2">{{ $school->modules->where('enabled', true)->map(fn ($m) => config('figureedu.modules.'.$m->module.'.name', $m->module))->join(', ') }}</dd></div>
            </dl>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-medium text-gray-900">Custom domains</h3>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($school->domains as $domain)
                        <li class="flex items-center justify-between py-2">
                            <span>{{ $domain->domain }} @if ($domain->is_primary)<span class="text-xs text-gray-500">primary</span>@endif</span>
                            <form method="POST" action="{{ route('admin.schools.domains.destroy', [$school, $domain]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">Remove</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-2 text-gray-500">None.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('admin.schools.domains.store', $school) }}" class="mt-4 flex gap-2">
                    @csrf
                    <x-text-input name="domain" placeholder="stmarysabuja.com.ng" class="block w-full" :value="old('domain')" />
                    <x-primary-button>Add</x-primary-button>
                </form>
                <x-input-error :messages="$errors->get('domain')" class="mt-2" />
            </div>
        </div>
    </div>
</x-app-layout>
