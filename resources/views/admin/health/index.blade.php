@php
    $pct = fn ($a, $b) => $b > 0 ? (int) round(100 * $a / $b) : null;
    $ago = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->diffForHumans(short: true) : 'never';
@endphp
<x-page title="School health" width="max-w-full">
    <p class="text-sm text-gray-600">Last login by role, scores entered against what is expected this term, fees collected against invoiced, open requests and days since the last visit. Red means it needs a call.</p>
    <x-table :headers="['School', ...array_map(fn ($r) => 'Last login: '.str_replace('_', ' ', $r), $roles), 'Score sheets started', 'Fees collected', 'Open tickets', 'Parent handovers', 'Store orders (30 days)', 'Since visit']">
        @foreach ($rows as $r)
            @php($grids = $pct($r['grids']['started'], $r['grids']['expected']))
            @php($fees = $pct($r['fees']['collected'], $r['fees']['expected']))
            <tr>
                <td class="p-3 font-medium"><a href="{{ route('admin.schools.show', $r['school']) }}" class="text-indigo-700 hover:underline">{{ $r['school']->name }}</a>
                    <span class="block text-xs text-gray-500">{{ ucfirst($r['school']->status) }} · {{ ucfirst($r['school']->plan) }}</span></td>
                @foreach ($roles as $role)
                    @php($t = $r['logins'][$role])
                    <td @class(['p-3 whitespace-nowrap', 'text-red-700' => ! $t || \Illuminate\Support\Carbon::parse($t)->lt(now()->subDays(14))])>{{ $ago($t) }}</td>
                @endforeach
                <td @class(['p-3', 'text-red-700' => $grids !== null && $grids < 50])>{{ $r['grids']['started'] }}/{{ $r['grids']['expected'] }}{{ $grids !== null ? " ({$grids}%)" : '' }}</td>
                <td @class(['p-3 whitespace-nowrap', 'text-red-700' => $fees !== null && $fees < 40])>{{ \App\Support\Money::format($r['fees']['collected']) }} / {{ \App\Support\Money::format($r['fees']['expected']) }}{{ $fees !== null ? " ({$fees}%)" : '' }}</td>
                <td @class(['p-3', 'text-red-700' => $r['open_tickets'] > 0])>{{ $r['open_tickets'] }}</td>
                <td class="p-3">{{ $r['open_handovers'] }}</td>
                <td class="p-3">{{ $r['store_orders'] ?? '–' }}</td>
                <td @class(['p-3', 'text-red-700' => $r['days_since_visit'] === null || $r['days_since_visit'] > 35])>{{ $r['days_since_visit'] === null ? 'no visit' : $r['days_since_visit'].' days' }}</td>
            </tr>
        @endforeach
    </x-table>
</x-page>
