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
            @if (session('error'))
                <p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>
            @endif

            <dl class="bg-white shadow-sm rounded-lg divide-y divide-gray-100 text-sm">
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Address</dt><dd class="sm:col-span-2">{{ $school->platformHost() }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Plan</dt><dd class="sm:col-span-2">{{ config('figureedu.plans.'.$school->plan.'.name') }}@if ($school->is_founding) · founding school @endif</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Status</dt><dd class="sm:col-span-2">{{ str_replace('_', ' ', $school->status) }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Setup fee</dt><dd class="sm:col-span-2">{{ $school->setup_fee_status }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Contact</dt><dd class="sm:col-span-2">{{ collect([$school->email, $school->phone])->filter()->join(' · ') ?: '—' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Account manager</dt><dd class="sm:col-span-2">{{ $school->accountManager?->name ?? 'Not assigned' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Users</dt><dd class="sm:col-span-2">{{ $userCount }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">WhatsApp</dt><dd class="sm:col-span-2">
                    @if ($whatsapp){{ $whatsapp->display_phone ?: $whatsapp->phone_number_id }} (own number, {{ strtolower(\App\Models\WhatsAppAccount::STATUSES[$whatsapp->status] ?? $whatsapp->status) }}){{ $whatsapp->last_error && ! $whatsapp->isLive() ? ' — '.$whatsapp->last_error : '' }}
                    @else Shared FigureEdu number @endif</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Campus group</dt><dd class="sm:col-span-2">
                    @if ($school->group)
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>{{ $school->group->name }} · {{ $school->group->campuses->map(fn ($c) => $c->campusLabel())->join(', ') }}</span>
                            <form method="POST" action="{{ route('admin.schools.link-owner', $school) }}">@csrf<button class="text-xs font-medium text-indigo-700 hover:underline">Link proprietor across campuses</button></form>
                        </div>
                    @else Single campus @endif</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-gray-500">Modules</dt><dd class="sm:col-span-2">{{ $school->modules->where('enabled', true)->map(fn ($m) => config('figureedu.modules.'.$m->module.'.name', $m->module))->join(', ') }}</dd></div>
            </dl>

            <div class="bg-white shadow-sm rounded-lg p-6" id="support-access">
                <h3 class="font-medium text-gray-900">Open a support visit</h3>
                @if ($supportOn)
                    <p class="mt-1 text-sm text-gray-600">See the school as one of its staff for {{ config('figureedu.security.support_minutes') }} minutes. Read-only: nothing can be saved. The proprietor is emailed your name and reason, and the visit is in the school's audit log.</p>
                    <form method="POST" action="{{ route('admin.schools.support-access', $school) }}" target="_blank" class="mt-4 grid gap-3 sm:grid-cols-2">
                        @csrf
                        <label class="text-sm"><span class="text-gray-600">View as</span>
                            <select name="as_user" class="input mt-1 w-full" required>@foreach ($supportUsers as $u)<option value="{{ $u->ulid }}">{{ $u->name }} · {{ $u->roles->pluck('name')->map(fn ($r) => config('figureedu.school_roles.'.$r, $r))->join(', ') }}</option>@endforeach</select></label>
                        <label class="text-sm"><span class="text-gray-600">Ticket (optional)</span><input name="ticket_ref" class="input mt-1 w-full" maxlength="60" placeholder="e.g. T-1042"></label>
                        <label class="text-sm sm:col-span-2"><span class="text-gray-600">Reason (the school reads this)</span><textarea name="reason" rows="2" class="input mt-1 w-full" minlength="15" maxlength="500" required placeholder="Bursar reports the term invoice total looks wrong for JSS 2."></textarea></label>
                        <div class="sm:col-span-2"><x-primary-button>Open read-only visit</x-primary-button></div>
                    </form>
                    <x-input-error :messages="$errors->get('reason')" class="mt-2" />
                    <x-input-error :messages="$errors->get('as_user')" class="mt-2" />
                @else
                    <p class="mt-1 text-sm text-gray-600">This school has turned off support visits. Ask the proprietor to turn them on under Sign-in and security, or to share their screen.</p>
                @endif
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-medium text-gray-900">Contracts</h3>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($school->contracts as $contract)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                @if ($contract->path)<a href="{{ route('admin.contracts.download', [$school, $contract]) }}" class="font-medium text-indigo-700 hover:underline">{{ $contract->title }}</a>@else<span class="font-medium text-gray-900">{{ $contract->title }}</span> <span class="text-xs text-gray-500">(no scan uploaded)</span>@endif
                                <div class="text-xs text-gray-500">Signed {{ $contract->signed_on?->format('j M Y') ?? '—' }} · @if ($contract->renews_on)<span class="{{ ['expired' => 'text-red-700', 'due' => 'text-amber-700'][$contract->renewalState()] ?? '' }}">renews {{ $contract->renews_on->format('j M Y') }}</span>@else no renewal date @endif · uploaded by {{ $contract->uploader?->name ?? '—' }}</div>
                                @if ($contract->notes)<div class="text-xs text-gray-600">{{ $contract->notes }}</div>@endif
                            </div>
                            <form method="POST" action="{{ route('admin.contracts.destroy', [$school, $contract]) }}" onsubmit="return confirm('Remove this contract and its file?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Remove</button></form>
                        </li>
                    @empty
                        <li class="py-2 text-gray-500">No contracts on file. Upload the signed service agreement and data processing agreement.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('admin.contracts.store', $school) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-2">
                    @csrf
                    <label class="text-sm"><span class="text-gray-600">Type</span>
                        <select name="kind" class="input mt-1 w-full">@foreach (\App\Models\SchoolContract::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label class="text-sm"><span class="text-gray-600">Title (optional)</span><input name="title" class="input mt-1 w-full" maxlength="120"></label>
                    <label class="text-sm"><span class="text-gray-600">Signed on</span><input type="date" name="signed_on" class="input mt-1 w-full"></label>
                    <label class="text-sm"><span class="text-gray-600">Renews on</span><input type="date" name="renews_on" class="input mt-1 w-full"></label>
                    <label class="text-sm sm:col-span-2"><span class="text-gray-600">Signed copy (PDF or image, 10 MB; optional)</span><input type="file" name="file" accept="application/pdf,image/*" class="mt-1 block text-sm"></label>
                    <label class="text-sm sm:col-span-2"><span class="text-gray-600">Notes</span><input name="notes" class="input mt-1 w-full" maxlength="1000"></label>
                    <div class="sm:col-span-2"><x-primary-button>Upload contract</x-primary-button></div>
                </form>
                <x-input-error :messages="$errors->get('file')" class="mt-2" />
                <x-input-error :messages="$errors->get('renews_on')" class="mt-2" />
            </div>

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
