<x-page title="Sign-in and security" width="max-w-4xl">
    @if (session('recovery_codes'))
        <section class="surface border-amber-300 bg-amber-50 p-6">
            <h2 class="text-sm font-semibold text-amber-900">Save your recovery codes now</h2>
            <p class="mt-1 text-sm text-amber-800">If you lose your phone, each code lets you sign in once. Write them down or print this page and keep it somewhere safe. They will not be shown again.</p>
            <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4">
                @foreach (session('recovery_codes') as $code)<li class="rounded bg-white px-2 py-1 text-center ring-1 ring-amber-200">{{ $code }}</li>@endforeach
            </ul>
        </section>
    @endif

    <section class="surface p-6" id="two-factor">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Two-step sign-in</h2>
                <p class="mt-1 max-w-2xl text-sm text-gray-600">After your password, enter a 6-digit code from an authenticator app on your phone (Google Authenticator, Microsoft Authenticator or Authy). Someone who learns your password still cannot get in.</p>
            </div>
            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $enabled ? 'bg-emerald-50 text-emerald-700' : ($required ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-600') }}">
                {{ $enabled ? 'On' : ($required ? 'Required for your role' : 'Off') }}
            </span>
        </div>

        @if ($enabled)
            <p class="mt-4 text-sm text-gray-700">{{ $codesLeft }} recovery {{ str('code')->plural($codesLeft) }} left.@if ($codesLeft < 3) <span class="text-amber-700">Make new ones soon.</span>@endif</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <form method="POST" action="{{ route('security.recovery') }}" class="space-y-2">@csrf
                    <x-field name="password" type="password" label="Your password" autocomplete="current-password" />
                    <x-secondary-button type="submit">Make new recovery codes</x-secondary-button>
                </form>
                @unless ($required)
                    <form method="POST" action="{{ route('security.disable') }}" class="space-y-2">@csrf @method('DELETE')
                        <x-field name="password" type="password" label="Your password" autocomplete="current-password" />
                        <x-danger-button>Turn off</x-danger-button>
                    </form>
                @endunless
            </div>
        @elseif ($qr)
            <div class="mt-5 grid gap-6 sm:grid-cols-[auto,1fr]">
                <div class="rounded-lg bg-white p-2 ring-1 ring-gray-200">{!! $qr !!}</div>
                <div class="space-y-3 text-sm text-gray-700">
                    <p><b>1.</b> Open your authenticator app and scan this code.</p>
                    <p class="text-xs text-gray-500">Can't scan? Type this key instead: <span class="select-all font-mono text-gray-800">{{ trim(chunk_split($secret, 4, ' ')) }}</span></p>
                    <p><b>2.</b> Enter the 6-digit code it shows.</p>
                    <form method="POST" action="{{ route('security.confirm') }}" class="flex flex-wrap items-end gap-2">@csrf
                        <x-field name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" />
                        <x-primary-button>Turn on</x-primary-button>
                    </form>
                </div>
            </div>
        @else
            <form method="POST" action="{{ route('security.begin') }}" class="mt-4">@csrf<x-primary-button>Set up two-step sign-in</x-primary-button></form>
        @endif
    </section>

    <section class="surface overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-6 py-4">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Where you're signed in</h2>
                <p class="text-xs text-gray-500">We email you when your account is used on a new device.</p>
            </div>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($sessions as $s)
                <li class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <span><b>{{ $s['label'] }}</b> <span class="text-gray-500">· {{ $s['ip'] }} · active {{ $s['last_active']->diffForHumans() }}</span></span>
                    @if ($s['current'])<span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700">this device</span>@endif
                </li>
            @endforeach
            @foreach ($devices as $d)
                <li class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <span>{{ $d->label }} <span class="text-gray-500">· last sign-in {{ $d->last_seen_at->diffForHumans() }} · first seen {{ $d->first_seen_at->format('j M Y') }}</span>
                        @if ($d->trusted_until?->isFuture())<span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">no code until {{ $d->trusted_until->format('j M') }}</span>@endif</span>
                    <form method="POST" action="{{ route('security.devices.forget', $d->id) }}">@csrf @method('DELETE')<button class="text-xs text-gray-500 hover:text-red-600">Forget</button></form>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('security.sign-out-others') }}" class="flex flex-wrap items-end gap-3 border-t border-gray-100 bg-gray-50 px-6 py-4">@csrf
            <x-field name="password" type="password" label="Your password" autocomplete="current-password" />
            <x-danger-button>Sign out of all other devices</x-danger-button>
            <p class="w-full text-xs text-gray-500">Use this if you signed in on a shared computer or think someone knows your password. "Remember me" and trusted devices stop working too.</p>
        </form>
    </section>

    @if ($canSetPolicy)
        <section class="surface p-6">
            <h2 class="text-sm font-semibold text-gray-900">Who must use two-step sign-in at {{ $school->name }}</h2>
            <p class="mt-1 text-sm text-gray-600">Strongly recommended for anyone who can see or move money. People in these roles are asked to set it up the next time they open a page.</p>
            <form method="POST" action="{{ route('security.policy') }}" class="mt-4">@csrf @method('PUT')
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (collect(config('figureedu.school_roles'))->except(['parent', 'student'])->merge(\App\Support\SchoolRoles::custom()) as $key => $label)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="roles[]" value="{{ $key }}" @checked(in_array($key, $policyRoles)) class="rounded border-gray-300 text-indigo-600"> {{ $label }}</label>
                    @endforeach
                </div>
                <x-primary-button class="mt-4">Save</x-primary-button>
            </form>
        </section>

        <section class="surface p-6" id="support-visits">
            <h2 class="text-sm font-semibold text-gray-900">Figuraid support visits</h2>
            <p class="mt-1 text-sm text-gray-600">When you ask for help, our support team can open a <strong>read-only</strong> visit for up to {{ config('figureedu.security.support_minutes') }} minutes to see what you see. They must give a reason, cannot change anything, and you are emailed every time.</p>
            <form method="POST" action="{{ route('security.support-access') }}" class="mt-4 flex items-center gap-3">@csrf @method('PUT')
                <input type="hidden" name="support_access" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="support_access" value="1" @checked($supportOn) class="rounded border-gray-300 text-indigo-600"> Allow support visits</label>
                <x-secondary-button type="submit">Save</x-secondary-button>
            </form>
            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500"><th class="py-2 pe-4">When</th><th class="py-2 pe-4">Support person</th><th class="py-2 pe-4">Viewed as</th><th class="py-2 pe-4">Reason</th><th class="py-2">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($visits as $visit)
                            <tr>
                                <td class="py-2 pe-4 whitespace-nowrap">{{ $visit->created_at->timezone('Africa/Lagos')->format('j M Y, g:i a') }}</td>
                                <td class="py-2 pe-4">{{ $visit->admin?->name }}</td>
                                <td class="py-2 pe-4">{{ $visit->asUser?->name }}</td>
                                <td class="py-2 pe-4">{{ $visit->reason }} @if ($visit->ticket_ref)<span class="text-gray-500">({{ $visit->ticket_ref }})</span>@endif</td>
                                <td class="py-2">{{ $visit->isLive() ? 'Open now' : 'Ended' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-3 text-gray-500">No support visits yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-page>
