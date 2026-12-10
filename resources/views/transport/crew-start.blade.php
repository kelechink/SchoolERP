<x-page title="My bus" width="max-w-xl">
    @foreach ($running as $t)
        <a href="{{ route('bus.trip', $t) }}" class="block rounded-lg bg-green-50 p-4 text-sm font-medium text-green-800 shadow-sm">{{ $t->bus->name }} is on its {{ $t->kind }} trip. Open it →</a>
    @endforeach
    @if ($buses->isEmpty())
        <x-card><p class="text-sm text-gray-600">You are not the driver or escort of a bus with a route. Ask the transport office to add you.</p></x-card>
    @else
        <x-card title="Start a trip" subtitle="Keep this page open on your phone during the trip, with location turned on. Parents see the bus only while the trip runs.">
            <form method="POST" action="{{ route('bus.start') }}" class="space-y-4">@csrf
                <x-select name="bus" label="Bus" :options="$buses->mapWithKeys(fn ($b) => [$b->ulid => $b->name.' · '.$b->route?->name])" />
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">Trip</legend>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        @foreach (\App\Models\BusTrip::KINDS as $k => $label)
                            <label class="flex items-center gap-2 rounded-md border border-gray-300 p-3 text-sm has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k)> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <button class="w-full rounded-md bg-indigo-700 px-4 py-3 text-base font-semibold text-white">Start trip</button>
            </form>
        </x-card>
    @endif
</x-page>
