<x-page title="Buses">
    @include('transport._nav')
    <p class="text-sm text-gray-600">Bus tracking is billed at {{ \App\Support\Money::format($perBus) }} per active bus per term, added to your FigureEdu invoice.</p>
    <div class="space-y-4">
        @forelse ($buses as $bus)
            <x-card>
                <form method="POST" action="{{ route('transport.buses.update', $bus) }}" class="grid gap-3 sm:grid-cols-6">@csrf @method('PUT')
                    <x-field name="name" label="Bus" :value="$bus->name" :id="'b'.$bus->id.'_name'" />
                    <x-field name="plate_number" label="Plate" :value="$bus->plate_number" :id="'b'.$bus->id.'_plate'" />
                    <x-field name="capacity" label="Seats" type="number" :value="$bus->capacity" :id="'b'.$bus->id.'_cap'" />
                    <x-select name="bus_route_id" label="Route" :options="$routes" :value="$bus->bus_route_id" placeholder="–" :id="'b'.$bus->id.'_route'" />
                    <x-select name="driver_id" label="Driver" :options="$staff" :value="$bus->driver_id" placeholder="–" :id="'b'.$bus->id.'_driver'" />
                    <x-select name="escort_id" label="Escort" :options="$staff" :value="$bus->escort_id" placeholder="–" :id="'b'.$bus->id.'_escort'" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="rounded border-gray-300" @checked($bus->is_active)> In service</label>
                    <div class="sm:col-span-5 flex items-center justify-end gap-3">
                        <a href="{{ route('transport.trips', ['bus' => $bus->ulid]) }}" class="text-sm text-indigo-700 underline">Trips</a>
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
            </x-card>
        @empty
            <x-card><p class="text-sm text-gray-500">No buses yet.</p></x-card>
        @endforelse
    </div>
    <x-card title="Add a bus" subtitle="The driver and escort need a login with the “Bus driver / escort” role to use the crew screen.">
        <form method="POST" action="{{ route('transport.buses.store') }}" class="grid gap-3 sm:grid-cols-6">@csrf
            <x-field name="name" label="Bus" placeholder="e.g. Bus 1" required />
            <x-field name="plate_number" label="Plate" />
            <x-field name="capacity" label="Seats" type="number" />
            <x-select name="bus_route_id" label="Route" :options="$routes" placeholder="–" />
            <x-select name="driver_id" label="Driver" :options="$staff" placeholder="–" />
            <x-select name="escort_id" label="Escort" :options="$staff" placeholder="–" />
            <div><x-primary-button>Add bus</x-primary-button></div>
        </form>
    </x-card>
</x-page>
