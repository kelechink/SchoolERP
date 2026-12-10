@props(['headers' => []])
<div {{ $attributes->merge(['class' => 'surface overflow-x-auto']) }}>
    <table class="data-table min-w-full text-sm">
        @if ($headers)
            <thead>
                <tr>
                    @foreach ($headers as $h)<th scope="col">{{ $h }}</th>@endforeach
                </tr>
            </thead>
        @endif
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
