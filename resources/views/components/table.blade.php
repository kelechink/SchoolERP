@props(['headers' => []])
<div {{ $attributes->merge(['class' => 'bg-white shadow-sm rounded-lg overflow-x-auto']) }}>
    <table class="min-w-full text-sm">
        @if ($headers)
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    @foreach ($headers as $h)<th class="p-3 font-medium whitespace-nowrap">{{ $h }}</th>@endforeach
                </tr>
            </thead>
        @endif
        <tbody class="divide-y divide-gray-100">{{ $slot }}</tbody>
    </table>
</div>
