<x-page :title="$route->name">
    @include('transport._nav')
    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Stops" subtitle="Tap the map to place a new stop, then name it. Parents are told when the bus comes within 600 m of their child's stop.">
            <div x-data="stopMap(@js($route->stops->map(fn ($s) => [$s->latitude, $s->longitude, $s->name])->values()))">
                <div x-ref="map" class="mb-4 h-72 rounded-md bg-gray-200" role="img" aria-label="Map of this route's stops"></div>
                <form method="POST" action="{{ route('transport.stops.store', $route) }}" class="grid grid-cols-2 gap-3">@csrf
                    <x-field name="name" label="New stop" placeholder="e.g. Gwarinpa 3rd Avenue junction" class="col-span-2" required />
                    <x-field name="latitude" label="Latitude" x-model="lat" required />
                    <x-field name="longitude" label="Longitude" x-model="lng" required />
                    <x-field name="morning_time" label="Morning pickup" type="time" />
                    <x-field name="afternoon_time" label="Afternoon drop-off" type="time" />
                    <div class="col-span-2"><x-primary-button>Add stop</x-primary-button></div>
                </form>
            </div>
            <ol class="mt-6 space-y-3 text-sm">
                @forelse ($route->stops as $stop)
                    <li x-data="{ edit: false }" class="rounded-md border border-gray-200 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span><span class="font-medium">{{ $loop->iteration }}. {{ $stop->name }}</span>
                                <span class="text-gray-500">{{ $stop->morning_time ? 'am '.substr($stop->morning_time, 0, 5) : '' }} {{ $stop->afternoon_time ? '· pm '.substr($stop->afternoon_time, 0, 5) : '' }}</span></span>
                            <button type="button" class="text-indigo-700 underline" @click="edit = !edit">Edit</button>
                        </div>
                        <form x-show="edit" x-cloak method="POST" action="{{ route('transport.stops.update', $stop) }}" class="mt-3 grid grid-cols-2 gap-2">@csrf @method('PUT')
                            <x-field name="name" label="Name" :value="$stop->name" class="col-span-2" />
                            <x-field name="latitude" label="Latitude" :value="$stop->latitude" />
                            <x-field name="longitude" label="Longitude" :value="$stop->longitude" />
                            <x-field name="morning_time" label="Morning" type="time" :value="$stop->morning_time ? substr($stop->morning_time, 0, 5) : ''" />
                            <x-field name="afternoon_time" label="Afternoon" type="time" :value="$stop->afternoon_time ? substr($stop->afternoon_time, 0, 5) : ''" />
                            <x-field name="sort" label="Order" type="number" :value="$stop->sort" />
                            <div class="flex items-end"><x-primary-button>Save</x-primary-button></div>
                        </form>
                        <form x-show="edit" x-cloak method="POST" action="{{ route('transport.stops.destroy', $stop) }}" class="mt-2" data-confirm="Remove this stop?">@csrf @method('DELETE')<button class="text-sm text-red-700 underline">Remove stop</button></form>
                    </li>
                @empty
                    <li class="text-gray-500">No stops yet.</li>
                @endforelse
            </ol>
        </x-card>

        <div class="space-y-6">
            <x-card title="Put children on this route">
                <form method="GET" class="mb-3">
                    <select name="arm" class="rounded-md border-gray-300 text-sm" aria-label="Class" data-autosubmit>
                        <option value="">Choose a class…</option>
                        @foreach ($arms as $id => $label)<option value="{{ $id }}" @selected($armId == $id)>{{ $label }}</option>@endforeach
                    </select>
                </form>
                @if ($armId)
                    @if ($candidates->isEmpty())
                        <p class="text-sm text-gray-500">Every child in this class is already on a route.</p>
                    @elseif ($route->stops->isEmpty())
                        <p class="text-sm text-gray-500">Add a stop first.</p>
                    @else
                        <form method="POST" action="{{ route('transport.routes.assign', $route) }}" class="space-y-3">@csrf
                            <div class="max-h-60 space-y-1 overflow-y-auto rounded-md border border-gray-200 p-2 text-sm">
                                @foreach ($candidates as $s)
                                    <label class="flex items-center gap-2"><input type="checkbox" name="students[]" value="{{ $s->ulid }}" class="rounded border-gray-300"> {{ $s->fullName() }} <span class="text-gray-500">{{ $s->admission_no }}</span></label>
                                @endforeach
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-select name="bus_stop_id" label="Stop" :options="$route->stops->pluck('name', 'id')" />
                                <x-select name="trips" label="Rides" :options="['both' => 'Morning and afternoon', 'morning' => 'Morning only', 'afternoon' => 'Afternoon only']" />
                            </div>
                            <x-input-error :messages="$errors->get('students')" />
                            <x-primary-button>Add to route</x-primary-button>
                        </form>
                    @endif
                @endif
            </x-card>

            <x-card :title="'Children on this route ('.$assignments->count().')'">
                <x-table :headers="['Child', 'Class', 'Stop', 'Rides', '']">
                    @forelse ($assignments as $a)
                        <tr>
                            <td class="p-2">{{ $a->student?->fullName() }}</td>
                            <td class="p-2">{{ $a->student?->currentEnrollment?->classArm?->label() }}</td>
                            <td class="p-2">{{ $a->stop?->name }}</td>
                            <td class="p-2">{{ $a->morning && $a->afternoon ? 'Both' : ($a->morning ? 'Morning' : 'Afternoon') }}</td>
                            <td class="p-2"><form method="POST" action="{{ route('transport.assignments.destroy', $a->id) }}">@csrf @method('DELETE')<button class="text-sm text-red-700 underline">Remove</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-2 text-gray-500">No children yet.</td></tr>
                    @endforelse
                </x-table>
            </x-card>

            <x-card title="Route details">
                <form method="POST" action="{{ route('transport.routes.update', $route) }}" class="space-y-3">@csrf @method('PUT')
                    <x-field name="name" label="Name" :value="$route->name" />
                    <x-field name="notes" label="Notes" :value="$route->notes" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="rounded border-gray-300" @checked($route->is_active)> In use</label>
                    <x-primary-button>Save</x-primary-button>
                </form>
            </x-card>
        </div>
    </div>
    @push('scripts')
    <script nonce="{{ Vite::cspNonce() }}">
        function stopMap(stops) {
            return {
                lat: '', lng: '', pin: null,
                async init() {
                    const M = await window.loadBusMap();
                    const map = M.map(this.$refs.map);
                    stops.forEach(([la, ln, n]) => M.stop(map, la, ln, n));
                    M.line(map, stops.map(([la, ln]) => [la, ln]));
                    M.fit(map, stops.map(([la, ln]) => [la, ln]));
                    map.on('click', (e) => {
                        this.lat = e.latlng.lat.toFixed(6); this.lng = e.latlng.lng.toFixed(6);
                        if (this.pin) this.pin.remove();
                        this.pin = M.bus(map, e.latlng.lat, e.latlng.lng, 'New stop');
                    });
                },
            };
        }
    </script>
    @endpush
</x-page>
