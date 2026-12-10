@foreach ($sections as $section)
    <x-card :title="$section['title']">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500"><tr>@foreach ($section['headings'] as $h)<th class="p-2 font-medium whitespace-nowrap">{{ $h }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($section['rows'] as $row)
                        <tr @class(['font-semibold' => ($row[0] ?? null) === 'Total'])>
                            @foreach ($row as $cell)
                                <td class="p-2 whitespace-nowrap">@if (is_array($cell))<a href="{{ $cell['url'] }}" class="text-indigo-700 underline">{{ $cell['v'] }}</a>@else{{ $cell }}@endif</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($section['headings']) }}" class="p-2 text-gray-500">Nothing to show.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @isset($section['note'])<p class="mt-2 text-xs text-gray-500">{{ $section['note'] }}</p>@endisset
    </x-card>
@endforeach
