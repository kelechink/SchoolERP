<x-portal title="Study helper consent for {{ $student->first_name }}">
    <a href="{{ route('portal.child', $student) }}" class="text-sm text-indigo-700 hover:underline">← {{ $student->first_name }}</a>

    <section class="mt-3 rounded-lg bg-white p-4 shadow-sm">
        <h2 class="font-medium">AI study helper: parent consent</h2>
        <p class="mt-1 text-xs text-gray-500">{{ $currentSchool->name }} · form version {{ $version }}</p>
        @if (session('status'))<p class="mt-3 rounded-md bg-green-50 p-2 text-sm text-green-800">{{ session('status') }}</p>@endif
        @if ($needsRenewal)<p class="mt-3 rounded-md bg-amber-50 p-2 text-sm text-amber-800">The form has changed since you last agreed. Please read it again: {{ $student->first_name }} can use the helper once you agree to this version.@if (isset(\App\Services\Study\StudyConsents::CHANGES[$version])) <br><b>What changed:</b> {{ \App\Services\Study\StudyConsents::CHANGES[$version] }}@endif</p>@endif

        <p class="mt-3 text-sm text-gray-700">Please read this before deciding. By agreeing, you confirm that:</p>
        <ol class="mt-2 list-decimal space-y-2 ps-5 text-sm text-gray-700">
            @foreach ($terms as $term)<li>{{ $term }}</li>@endforeach
        </ol>

        @if ($consented)
            <p class="mt-4 text-sm text-emerald-700">You agreed on {{ $student->study_consent_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}. {{ $student->first_name }} can use the study helper.</p>
            <form method="POST" action="{{ route('portal.study.consent', $student) }}" class="mt-3" data-confirm="Turn off the study helper for {{ $student->first_name }}?">@csrf @method('PUT')
                <input type="hidden" name="consent" value="0">
                <button class="rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700">Withdraw consent and turn it off</button>
            </form>
        @else
            <form method="POST" action="{{ route('portal.study.consent', $student) }}" class="mt-4 space-y-3">@csrf @method('PUT')
                <input type="hidden" name="consent" value="1">
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="agree" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" required>
                    <span>I am {{ $student->first_name }}'s parent or guardian. I have read this form and I agree to {{ $student->first_name }} using the AI study helper.</span></label>
                @error('agree')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <div class="flex flex-wrap gap-3">
                    <button class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">I agree: turn it on</button>
                    <a href="{{ route('portal.child', $student) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700">Not now</a>
                </div>
            </form>
        @endif
    </section>

    @if ($chatCount > 0)
        <section class="mt-4 rounded-lg bg-white p-4 shadow-sm">
            <h3 class="text-sm font-medium">{{ $student->first_name }}'s chats</h3>
            <p class="mt-1 text-sm text-gray-600">{{ $chatCount }} {{ \Illuminate\Support\Str::plural('chat', $chatCount) }} saved. You can have them deleted now instead of waiting for them to expire.</p>
            <form method="POST" action="{{ route('portal.study.chats.delete', $student) }}" class="mt-3" data-confirm="Delete all of {{ $student->first_name }}'s study chats? This cannot be undone.">@csrf @method('DELETE')
                <button class="rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700">Delete chats</button>
            </form>
        </section>
    @endif

    @if ($history->isNotEmpty())
        <section class="mt-4 rounded-lg bg-white p-4 shadow-sm">
            <h3 class="text-sm font-medium">Record of decisions</h3>
            <ul class="mt-2 space-y-1 text-sm text-gray-600">
                @foreach ($history as $row)
                    <li>{{ $row->created_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}: {{ $row->action === 'given' ? 'Agreed' : 'Withdrawn' }} by {{ $row->guardian?->name ?? 'a parent' }} (form {{ $row->form_version }})</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-portal>
