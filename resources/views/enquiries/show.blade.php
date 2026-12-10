@php
    $tz = config('figureedu.timezone');
    $icons = ['note' => '📝', 'call' => '📞', 'message' => '💬', 'stage' => '➜', 'visit' => '🏫'];
@endphp
<x-page :title="$enquiry->parent_name" width="max-w-6xl">
    <x-slot name="actions"><x-button-link :href="route('enquiries.index')">All enquiries</x-button-link></x-slot>
    @if (session('error'))<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-gray-600"><a class="font-medium text-indigo-700" href="tel:{{ $enquiry->phone }}">{{ \App\Support\Phone::local($enquiry->phone) }}</a>
                            @if ($enquiry->email) · {{ $enquiry->email }}@endif</p>
                        <p class="mt-1 text-sm">{{ $enquiry->child_name ?: 'Child not named' }}{{ $enquiry->schoolClass ? ' · interested in '.$enquiry->schoolClass->name : '' }}
                            · {{ \App\Models\Enquiry::SOURCES[$enquiry->source] ?? $enquiry->source }} · enquired {{ $enquiry->created_at->timezone($tz)->format('j M Y') }}</p>
                        @if ($enquiry->application)<p class="mt-1 text-sm">Application: <a class="text-indigo-700 underline" href="{{ route('admissions.show', $enquiry->application) }}">{{ $enquiry->application->number }}</a></p>@endif
                        @if ($enquiry->student)<p class="mt-1 text-sm text-emerald-700">Enrolled as {{ $enquiry->student->fullName() }} ({{ $enquiry->student->admission_no }})</p>@endif
                    </div>
                    <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="flex items-end gap-2" x-data="{ stage: '{{ $enquiry->stage }}' }">@csrf
                        <input type="hidden" name="action" value="stage">
                        <x-select name="stage" label="Stage" :options="\App\Models\Enquiry::STAGES" :value="$enquiry->stage" x-model="stage" />
                        <input name="reason" x-show="stage === 'lost'" x-cloak placeholder="Reason (optional)" class="rounded-md border-gray-300 text-sm" value="{{ $enquiry->lost_reason }}">
                        <x-secondary-button type="submit">Move</x-secondary-button>
                    </form>
                </div>
                @if ($enquiry->notes)<p class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm">{{ $enquiry->notes }}</p>@endif
            </x-card>

            <x-card title="Send a message" subtitle="Goes by WhatsApp, or SMS if WhatsApp fails.">
                <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="space-y-3" x-data="{ body: '' }">@csrf
                    <input type="hidden" name="action" value="message">
                    <textarea name="body" rows="3" maxlength="640" x-model="body" class="block w-full rounded-md border-gray-300 text-sm" placeholder="Dear {{ $enquiry->parent_name }}, …" required></textarea>
                    <div class="flex items-center justify-between">
                        <span class="text-xs text-gray-500"><span x-text="body.length"></span>/640</span>
                        <x-primary-button>Send</x-primary-button>
                    </div>
                </form>
            </x-card>

            <x-card title="Activity">
                <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="mb-4 flex flex-wrap items-start gap-2">@csrf
                    <select name="action" class="rounded-md border-gray-300 text-sm" aria-label="Kind"><option value="note">Note</option><option value="call">Call</option></select>
                    <input name="body" required maxlength="2000" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm" placeholder="What happened? e.g. Called, will visit on Saturday.">
                    <x-secondary-button type="submit">Add</x-secondary-button>
                </form>
                <ol class="relative space-y-4 border-l border-gray-200 pl-5">
                    @foreach ($enquiry->activities as $a)
                        <li>
                            <span class="absolute -left-2.5 flex h-5 w-5 items-center justify-center rounded-full bg-white text-xs ring-1 ring-gray-200">{{ $icons[$a->kind] ?? '•' }}</span>
                            <p class="whitespace-pre-line text-sm">{{ $a->body }}</p>
                            <p class="text-xs text-gray-500">{{ $a->user?->name ?? 'Automatic' }} · {{ $a->created_at->timezone($tz)->format('D j M, g:ia') }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Follow-up">
                <p class="text-sm">{{ $enquiry->follow_ups_sent }} automatic message(s) sent.
                    @if ($enquiry->last_contacted_at) Last contact {{ $enquiry->last_contacted_at->timezone($tz)->diffForHumans() }}.@endif</p>
                @if (! $enquiry->isOpen())
                    <p class="mt-2 text-sm text-gray-600">Follow-ups have stopped: this enquiry is {{ strtolower(\App\Models\Enquiry::STAGES[$enquiry->stage]) }}.</p>
                @elseif ($enquiry->stage === 'applied')
                    <p class="mt-2 text-sm text-gray-600">They have applied, so the admissions messages take over.</p>
                @elseif ($enquiry->auto_follow_up && $enquiry->next_follow_up_at)
                    <p class="mt-2 text-sm">Next message: <strong>{{ $enquiry->next_follow_up_at->timezone($tz)->format('D j M') }}</strong></p>
                    @if ($preview)<p class="mt-2 rounded-md bg-indigo-50 p-3 text-xs text-indigo-950">{{ $preview }}</p>@endif
                @else
                    <p class="mt-2 text-sm text-gray-600">Automatic follow-ups are off for this family.</p>
                @endif
                @if ($enquiry->isOpen())
                    <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="action" value="follow_up">
                        <x-field name="at" label="Follow up on" type="datetime-local" :value="($enquiry->next_follow_up_at ?? now()->addDays(2))->timezone($tz)->format('Y-m-d\TH:i')" /><x-secondary-button type="submit">Set</x-secondary-button></form>
                    <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="mt-2">@csrf<input type="hidden" name="action" value="auto"><input type="hidden" name="on" value="{{ $enquiry->auto_follow_up ? 0 : 1 }}">
                        <button class="text-sm text-indigo-700 hover:underline">{{ $enquiry->auto_follow_up ? 'Stop automatic messages' : 'Start automatic messages' }}</button></form>
                @endif
            </x-card>

            <x-card title="Details">
                <form method="POST" action="{{ route('enquiries.act', $enquiry) }}" class="space-y-3">@csrf<input type="hidden" name="action" value="details">
                    <x-field name="parent_name" label="Parent's name" :value="$enquiry->parent_name" required />
                    <x-field name="phone" label="Phone" :value="\App\Support\Phone::local($enquiry->phone)" required />
                    <x-field name="email" label="Email" :value="$enquiry->email" />
                    <x-field name="child_name" label="Child's name" :value="$enquiry->child_name" />
                    <x-select name="school_class_id" label="Class of interest" :options="$classes" :value="$enquiry->school_class_id" placeholder="Not sure yet" />
                    <x-select name="source" label="Source" :options="\App\Models\Enquiry::SOURCES" :value="$enquiry->source" />
                    <x-select name="assigned_to" label="Looked after by" :options="$staff" :value="$enquiry->assigned_to" placeholder="Nobody yet" />
                    <x-field name="notes" label="Notes" type="textarea" :value="$enquiry->notes" />
                    <x-primary-button>Save</x-primary-button>
                </form>
            </x-card>
        </div>
    </div>
</x-page>
