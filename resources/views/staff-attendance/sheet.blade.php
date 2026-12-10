<x-page title="Staff attendance" width="max-w-6xl">
    <form method="GET" class="flex items-end gap-2"><x-field name="date" label="Date" type="date" :value="$date->toDateString()" /><x-secondary-button type="submit">Open</x-secondary-button></form>
    <form method="POST" action="{{ route('staff-attendance.save') }}">
        @csrf <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <x-table :headers="['Staff', 'Department', 'Status', 'In', 'Out']">
            @foreach ($staff as $s)
                @php($r = $records[$s->id] ?? null)
                @php($status = $r?->status ?? (isset($onLeave[$s->id]) ? 'on_leave' : null))
                <tr>
                    <td class="p-3">{{ $s->fullName() }}</td>
                    <td class="p-3 text-xs">{{ $s->department?->name }}</td>
                    <td class="p-2"><select name="rows[{{ $s->id }}][status]" class="border-gray-300 rounded-md text-sm" aria-label="Status for {{ $s->fullName() }}">
                        @foreach (['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'on_leave' => 'On leave'] as $k => $v)<option value="{{ $k }}" @selected(($status ?? 'absent') === $k)>{{ $v }}</option>@endforeach
                    </select></td>
                    <td class="p-2"><input type="time" name="rows[{{ $s->id }}][clock_in]" value="{{ $r?->clock_in ? substr($r->clock_in, 0, 5) : '' }}" class="border-gray-300 rounded-md text-sm" aria-label="In"></td>
                    <td class="p-2"><input type="time" name="rows[{{ $s->id }}][clock_out]" value="{{ $r?->clock_out ? substr($r->clock_out, 0, 5) : '' }}" class="border-gray-300 rounded-md text-sm" aria-label="Out"></td>
                </tr>
            @endforeach
        </x-table>
        <div class="mt-3"><x-primary-button>Save</x-primary-button></div>
    </form>
</x-page>
