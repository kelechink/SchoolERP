<x-card>
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <x-field name="from" label="From" type="date" :value="$from->toDateString()" />
        <x-field name="to" label="To" type="date" :value="$to->toDateString()" />
        <x-secondary-button type="submit">Show</x-secondary-button>
    </form>
</x-card>
