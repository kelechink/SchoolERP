<x-page title="Schemes of work" width="max-w-5xl">
    @include('lesson-notes._tabs')
    @if (! $term)
        <x-card><p class="text-sm text-gray-600">There is no current term. Set one up in School setup first.</p></x-card>
    @else
        <p class="text-sm text-gray-600">{{ $term->name }}: plan what each class will be taught in your subject, week by week, and send it to your head of department. Your weekly lesson notes then pick up each week's topic.</p>

        @if ($pairs->isNotEmpty())
            <x-card title="Your classes this term">
                <x-table :headers="['Class and subject', 'Weeks planned', 'Status', '']">
                    @foreach ($mine as $row)
                        <tr>
                            <td class="p-3 font-medium">{{ $row['label'] }}</td>
                            <td class="p-3">{{ $row['scheme']?->weeks()->count() ?? 0 }}</td>
                            <td class="p-3">{{ $row['scheme'] ? \App\Models\SchemeOfWork::STATUSES[$row['scheme']->status] : 'Not started' }}</td>
                            <td class="p-3 text-right">
                                @if ($row['scheme'])
                                    <a href="{{ route('schemes.show', $row['scheme']) }}" class="text-indigo-700 underline">{{ $row['scheme']->isEditable() ? 'Continue' : 'View' }}</a>
                                @else
                                    <form method="POST" action="{{ route('schemes.store') }}" class="inline-flex items-center gap-3">@csrf
                                        <input type="hidden" name="pair" value="{{ $row['key'] }}">
                                        <label class="text-xs text-gray-600"><input type="checkbox" name="copy" value="1" class="rounded border-gray-300" checked> start from last session's</label>
                                        <x-secondary-button type="submit">Start</x-secondary-button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        @endif

        @if ($toReview !== null)
            <x-card :title="request('all') ? 'Schemes from your team this term' : 'Waiting for your review'">
                <p class="mb-3 text-sm"><a href="{{ route('schemes.index', request('all') ? [] : ['all' => 1]) }}" class="text-indigo-700 underline">{{ request('all') ? 'Show only those waiting' : 'Show all from your team' }}</a></p>
                <x-table :headers="['Teacher', 'Class', 'Subject', 'Status', '']">
                    @forelse ($toReview as $s)
                        <tr>
                            <td class="p-3">{{ $s->staff->fullName() }}</td><td class="p-3">{{ $s->schoolClass->name }}</td><td class="p-3">{{ $s->subject->name }}</td>
                            <td class="p-3">{{ \App\Models\SchemeOfWork::STATUSES[$s->status] }}</td>
                            <td class="p-3 text-right"><a href="{{ route('schemes.show', $s) }}" class="text-indigo-700 underline">{{ $s->status === 'submitted' ? 'Review' : 'View' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-3 text-gray-500">Nothing waiting.</td></tr>
                    @endforelse
                </x-table>
            </x-card>
        @endif
    @endif
</x-page>
