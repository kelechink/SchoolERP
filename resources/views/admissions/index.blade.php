@php($badge = ['pending_fee' => 'bg-amber-100 text-amber-800', 'new' => 'bg-sky-100 text-sky-800', 'test_scheduled' => 'bg-indigo-100 text-indigo-800', 'offered' => 'bg-green-100 text-green-800', 'admitted' => 'bg-green-600 text-white', 'rejected' => 'bg-gray-100 text-gray-700', 'withdrawn' => 'bg-gray-100 text-gray-500'])
<x-page title="Admissions">
    <x-slot name="actions"><x-button-link :href="$formUrl" target="_blank">Open the public form</x-button-link></x-slot>
    <div class="grid gap-3 grid-cols-2 sm:grid-cols-4 lg:grid-cols-7">
        @foreach (\App\Models\Application::STATUSES as $key => $label)
            <a href="{{ route('admissions.index', ['status' => $key]) }}" class="rounded-lg bg-white p-3 shadow-sm {{ $status === $key ? 'ring-2 ring-indigo-600' : '' }}">
                <p class="text-xs text-gray-500">{{ $label }}</p><p class="text-xl font-semibold">{{ $counts[$key] ?? 0 }}</p>
            </a>
        @endforeach
    </div>
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <x-select name="status" label="Show" :options="['open' => 'Still open', 'all' => 'All'] + \App\Models\Application::STATUSES" :value="$status" />
        <x-select name="class" label="Class" :options="$classes" :value="request('class')" placeholder="All classes" />
        <x-field name="q" label="Search" :value="request('q')" placeholder="Name, number or phone" />
        <x-secondary-button type="submit">Filter</x-secondary-button>
    </form>
    <x-table :headers="['Number', 'Child', 'Class', 'Age', 'Parent', 'Received', 'Status']">
        @forelse ($applications as $a)
            <tr>
                <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('admissions.show', $a) }}">{{ $a->number }}</a></td>
                <td class="p-3 font-medium">{{ $a->fullName() }}</td>
                <td class="p-3">{{ $a->schoolClass->name }}</td>
                <td class="p-3">{{ $a->ageOn() }}</td>
                <td class="p-3">{{ $a->parent_name }}<br><span class="text-xs text-gray-500">{{ \App\Support\Phone::local($a->parent_phone) }}</span></td>
                <td class="p-3">{{ $a->created_at->format('j M Y') }}</td>
                <td class="p-3"><span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$a->status] }}">{{ \App\Models\Application::STATUSES[$a->status] }}</span>
                    @if ($a->status === 'test_scheduled')<br><span class="text-xs text-gray-500">{{ $a->test_at->timezone(config('figureedu.timezone'))->format('j M, g:ia') }}</span>@endif
                    @if ($a->accepted_at && $a->status === 'offered')<br><span class="text-xs text-green-700">Parent accepted</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No applications here. Share the form link on your website, WhatsApp status and flyers: {{ $formUrl }}</td></tr>
        @endforelse
    </x-table>
    {{ $applications->links() }}

    <x-card title="Form settings">
        <form method="POST" action="{{ route('admissions.settings') }}" class="grid gap-3 sm:grid-cols-3 items-end">@csrf @method('PUT')
            <x-field name="form_fee" label="Form fee (₦, 0 for free)" :value="\App\Support\Money::naira($fee)" />
            <label class="inline-flex items-center gap-2 text-sm pb-2"><input type="hidden" name="open" value="0"><input type="checkbox" name="open" value="1" class="rounded border-gray-300" @checked($currentSchool->setting('admissions.open'))> Taking applications</label>
            <div></div>
            <x-field name="intro" label="Note at the top of the form (dates, entry requirements)" type="textarea" :value="$currentSchool->setting('admissions.intro')" class="sm:col-span-2" />
            <div><x-primary-button>Save</x-primary-button></div>
        </form>
    </x-card>
</x-page>
