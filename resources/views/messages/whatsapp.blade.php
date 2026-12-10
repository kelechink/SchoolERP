@php
    $live = $account?->isLive();
    $var = '{'.'{1}'.'}';
    $tone = ['connected' => 'bg-emerald-50 text-emerald-800 ring-emerald-200', 'failed' => 'bg-red-50 text-red-800 ring-red-200', 'paused' => 'bg-amber-50 text-amber-800 ring-amber-200', 'draft' => 'bg-gray-50 text-gray-700 ring-gray-200'];
@endphp
<x-page title="WhatsApp number" width="max-w-6xl">
    @include('messages._tabs')
    @if (session('error'))<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif

    <div class="grid gap-4 md:grid-cols-3">
        <x-card class="md:col-span-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Parents receive messages from</p>
            @if ($live)
                <p class="mt-2 text-2xl font-semibold">{{ $account->display_phone ?: $account->phone_number_id }}</p>
                <p class="text-sm text-gray-600">{{ $account->verified_name ?: $currentSchool->name }} · your own WhatsApp Business number
                    @if ($account->quality_rating)· quality <span class="font-medium">{{ \Illuminate\Support\Str::title($account->quality_rating) }}</span>@endif</p>
            @else
                <p class="mt-2 text-2xl font-semibold">The shared FigureEdu number</p>
                <p class="text-sm text-gray-600">Nothing to set up, and messages are included in your plan. Parents see "FigureEdu" on the chat, with your school's name in each message.</p>
            @endif
            @if ($account)
                <p class="mt-3 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-medium ring-1 {{ $tone[$account->status] ?? $tone['draft'] }}">
                    {{ \App\Models\WhatsAppAccount::STATUSES[$account->status] ?? $account->status }}
                    @if ($account->checked_at) · checked {{ $account->checked_at->diffForHumans() }}@endif
                </p>
                @if ($account->last_error && ! $live)<p class="mt-2 text-sm text-red-700">{{ $account->last_error }}</p>@endif
            @endif
        </x-card>
        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Sent this month</p>
            <dl class="mt-2 space-y-1 text-sm">
                <div class="flex justify-between"><dt>WhatsApp, your number</dt><dd class="font-semibold">{{ number_format($usage['own'] ?? 0) }}</dd></div>
                <div class="flex justify-between"><dt>WhatsApp, shared number</dt><dd class="font-semibold">{{ number_format($usage['shared'] ?? 0) }}</dd></div>
                <div class="flex justify-between"><dt>SMS (fallback)</dt><dd class="font-semibold">{{ number_format($sms) }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-gray-500">Parent chat messages inside the app are free and not counted here.</p>
        </x-card>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <x-card class="lg:col-span-3">
            <h3 class="font-semibold">{{ $account ? 'Your number details' : 'Connect your own number' }}</h3>
            <p class="mt-1 text-sm text-gray-600">Copy these from Meta's WhatsApp Manager. We check them with Meta before switching over, and keep the token encrypted.</p>
            <form method="POST" action="{{ route('whatsapp.save') }}" class="mt-4 grid gap-4 sm:grid-cols-2">@csrf @method('PUT')
                <x-field name="phone_number_id" label="Phone number ID" :value="old('phone_number_id', $account?->phone_number_id)" required inputmode="numeric" help="WhatsApp Manager → Phone numbers → the ID under your number." />
                <x-field name="business_account_id" label="WhatsApp Business account ID" :value="old('business_account_id', $account?->business_account_id)" inputmode="numeric" help="Needed so we can check your template is approved." />
                <div class="sm:col-span-2">
                    <x-field name="access_token" label="Permanent access token" type="password" autocomplete="off"
                        :help="$account ? 'Saved: '.$account->maskedToken().'. Leave empty to keep it.' : 'A System User token with whatsapp_business_messaging permission. Temporary 24-hour tokens stop working.'" />
                </div>
                <x-field name="template" label="Message template name" :value="old('template', $account?->template)" placeholder="school_notice" :help="'An approved Utility template with one variable, '.$var.'. Used for messages the school starts.'" />
                <x-field name="template_language" label="Template language" :value="old('template_language', $account?->template_language ?? 'en')" help="As set in Meta, e.g. en or en_US." />
                <div class="sm:col-span-2">
                    <x-field name="app_secret" label="App secret (only if you use your own Meta app)" type="password" autocomplete="off"
                        :help="$account?->app_secret ? 'Saved. Leave empty to keep it.' : 'Lets us check that replies really come from Meta. Leave empty if FigureEdu set up the app for you.'" />
                </div>
                <div class="sm:col-span-2 flex flex-wrap gap-2">
                    <x-primary-button>{{ $account ? 'Save and check again' : 'Check and connect' }}</x-primary-button>
                </div>
            </form>

            @if ($account)
                <div class="mt-6 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                    <form method="POST" action="{{ route('whatsapp.test') }}" class="flex items-end gap-2">@csrf
                        <x-field name="phone" label="Send a test to" placeholder="0803 000 0000" />
                        <x-secondary-button type="submit">Send test</x-secondary-button>
                    </form>
                    <form method="POST" action="{{ route('whatsapp.check') }}">@csrf<x-secondary-button type="submit">Check now</x-secondary-button></form>
                    <form method="POST" action="{{ route('whatsapp.toggle') }}">@csrf<x-secondary-button type="submit">{{ $account->status === 'paused' ? 'Resume' : 'Pause (use shared number)' }}</x-secondary-button></form>
                    <form method="POST" action="{{ route('whatsapp.destroy') }}" onsubmit="return confirm('Disconnect your number and delete the saved token?')">@csrf @method('DELETE')
                        <x-danger-button>Disconnect</x-danger-button></form>
                </div>
            @endif
        </x-card>

        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <h3 class="font-semibold">Shared number or your own?</h3>
                <ul class="mt-2 space-y-2 text-sm text-gray-700">
                    <li><span class="font-medium">Shared (default):</span> works on day one. Messages are included in your plan's allowance.</li>
                    <li><span class="font-medium">Your own:</span> parents see your school's name and logo on WhatsApp and can save the number. Replies come straight to your Parent inbox. Meta bills you directly per conversation, and you keep the number if you ever leave.</li>
                </ul>
            </x-card>
            <x-card>
                <h3 class="font-semibold">How to set it up (about 30 minutes)</h3>
                <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-sm text-gray-700">
                    <li>Create a Meta Business account at business.facebook.com and verify the school (CAC certificate).</li>
                    <li>In WhatsApp Manager, add a phone number that is <em>not</em> already used on the WhatsApp app, and verify it by SMS or call.</li>
                    <li>Add a payment card for conversation charges.</li>
                    <li>Create a <strong>Utility</strong> template, e.g. <code>school_notice</code>, with the body <code>{{ $var }}</code>, and wait for approval (usually minutes).</li>
                    <li>Under Business settings → System users, create a system user. Give it your WhatsApp account, and generate a token with <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>.</li>
                    <li>Paste the IDs and token here and press <strong>Check and connect</strong>.</li>
                </ol>
            </x-card>
            @if ($account)
                <x-card>
                    <h3 class="font-semibold">Receive replies (webhook)</h3>
                    <p class="mt-1 text-sm text-gray-600">In your Meta app → WhatsApp → Configuration, set:</p>
                    <dl class="mt-2 space-y-2 text-sm">
                        <div><dt class="text-xs text-gray-500">Callback URL</dt><dd class="break-all rounded bg-gray-50 p-2 font-mono text-xs">{{ $webhookUrl }}</dd></div>
                        <div><dt class="text-xs text-gray-500">Verify token</dt><dd class="rounded bg-gray-50 p-2 font-mono text-xs">{{ $account->verify_token }}</dd></div>
                    </dl>
                    <p class="mt-2 text-xs text-gray-500">Subscribe to the <code>messages</code> field.
                        {{ $account->webhook_seen_at ? 'Last heard from Meta '.$account->webhook_seen_at->diffForHumans().'.' : 'We have not heard from Meta on this URL yet.' }}</p>
                </x-card>
            @endif
        </div>
    </div>
</x-page>
