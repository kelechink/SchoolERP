<x-portal :title="$student->first_name.': '.$term->label()">
    <section class="bg-white rounded-lg shadow-sm p-4 grid grid-cols-2 gap-2 text-sm">
        <div>Average<br><strong class="text-lg">{{ number_format($summary->average, 2) }}</strong></div>
        @if ($positionsEnabled)<div>Position<br><strong class="text-lg">{{ $summary->position }}</strong> of {{ $summary->out_of }}</div>@endif
        <div>Subjects<br><strong>{{ $summary->subjects_count }}</strong></div>
        <div>Total<br><strong>{{ number_format($summary->total, 1) }}</strong></div>
    </section>
    @if ($access === 'full')
        <section class="bg-white rounded-lg shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600"><tr><th class="p-2 text-left">Subject</th><th class="p-2">Total</th><th class="p-2">Grade</th></tr></thead>
                <tbody class="divide-y">@foreach ($subjects as $s)<tr><td class="p-2">{{ $s->subject->name }}</td><td class="p-2 text-center">{{ number_format($s->total, 1) }}</td><td class="p-2 text-center">{{ $s->grade }}</td></tr>@endforeach</tbody>
            </table>
        </section>
        <a href="{{ route('portal.report-card', [$student, $term]) }}" class="block text-center rounded-md bg-indigo-700 text-white py-3 font-semibold">Download report card (PDF)</a>
    @else
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">The full report card is available once fees are cleared. Please contact the bursary.</p>
    @endif
</x-portal>
