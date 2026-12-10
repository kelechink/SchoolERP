<x-page title="Contracts" width="max-w-6xl">
    <p class="text-sm text-gray-600">Signed service agreements and data processing agreements, with renewal dates. Upload or remove them from each school's page.</p>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="surface overflow-hidden">
            <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Renewals due in 60 days or overdue</h2></div>
            <table class="data-table w-full">
                <thead><tr><th>School</th><th>Agreement</th><th>Renews</th></tr></thead>
                <tbody>
                    @forelse ($due as $c)
                        <tr>
                            <td><a href="{{ route('admin.schools.show', $c->school) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $c->school->name }}</a></td>
                            <td>{{ $c->title }}</td>
                            <td class="{{ $c->renewalState() === 'expired' ? 'text-red-700 font-medium' : 'text-amber-700' }}">{{ $c->renews_on->format('j M Y') }}{{ $c->renewalState() === 'expired' ? ' · expired' : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-gray-500">Nothing due.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        <section class="surface overflow-hidden">
            <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Missing paperwork</h2></div>
            <table class="data-table w-full">
                <thead><tr><th>School</th><th>Missing</th></tr></thead>
                <tbody>
                    @forelse ($missing as $s)
                        <tr>
                            <td><a href="{{ route('admin.schools.show', $s) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $s->name }}</a></td>
                            <td class="text-red-700">{{ collect(['service_agreement' => 'Service agreement', 'dpa' => 'Data processing agreement'])->filter(fn ($l, $k) => $s->contracts->where('kind', $k)->isEmpty())->join(', ') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-gray-500">Every school has both agreements on file.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="surface overflow-hidden">
        <table class="data-table w-full">
            <thead><tr><th>School</th><th>Service agreement</th><th>Data processing agreement</th><th>Other</th></tr></thead>
            <tbody>
                @foreach ($schools as $s)
                    <tr>
                        <td><a href="{{ route('admin.schools.show', $s) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $s->name }}</a></td>
                        @foreach (['service_agreement', 'dpa', 'other'] as $kind)
                            @php($c = $s->contracts->where('kind', $kind)->sortByDesc('signed_on')->first())
                            <td>@if ($c)@if ($c->path)<a href="{{ route('admin.contracts.download', [$s, $c]) }}" class="text-indigo-700 hover:underline">Signed {{ $c->signed_on?->format('j M Y') ?? '—' }}</a>@else Signed {{ $c->signed_on?->format('j M Y') ?? '—' }} <span class="text-xs text-gray-400">(no scan)</span>@endif@if ($c->renews_on)<div class="text-xs text-gray-500">renews {{ $c->renews_on->format('j M Y') }}</div>@endif @else<span class="text-gray-400">—</span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</x-page>
