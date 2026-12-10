@php($m = fn ($k) => \App\Support\Money::format($k))
<x-portal title="My children">
    @forelse ($children as $c)
        <a href="{{ route('portal.child', $c['student']) }}" data-tour="child-card" class="block bg-white rounded-lg shadow-sm p-4 hover:ring-2 ring-indigo-200">
            <div class="flex items-center justify-between">
                <div>
                    <p class="font-semibold">{{ $c['student']->first_name }} {{ $c['student']->last_name }}</p>
                    <p class="text-sm text-gray-600">{{ $c['arm']?->label() ?? 'Class not set' }}</p>
                </div>
                <span aria-hidden="true" class="text-gray-400">›</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
                <div class="rounded {{ $c['balance'] > 0 ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800' }} p-2">
                    {{ $c['balance'] > 0 ? 'Fees owing' : 'Fees' }}<br><strong>{{ $c['balance'] > 0 ? $m($c['balance']) : 'Paid up' }}</strong>
                </div>
                <div class="rounded bg-gray-50 p-2">Attendance this term<br>
                    <strong>{{ $c['attendance'] ? ($c['attendance']['present'] + $c['attendance']['late']).' days in, '.$c['attendance']['absent'].' absent' : '–' }}</strong></div>
            </div>
        </a>
    @empty
        <p class="bg-white rounded-lg p-4 text-sm">No children are linked to this phone number. Please contact the school.</p>
    @endforelse

    @if ($currentSchool->hasModule('inventory') && $children->isNotEmpty())
        <a href="{{ route('portal.store') }}" class="block bg-white rounded-lg shadow-sm p-4 hover:ring-2 ring-indigo-200">
            <span class="font-medium">School store</span><span class="block text-sm text-gray-600">Books, uniforms and supplies for your child's class. Pay online and collect at school.</span>
        </a>
    @endif

    @if ($currentSchool->hasModule('bus_tracking') && \App\Models\BusAssignment::whereIn('student_id', $children->pluck('id'))->exists())
        <a href="{{ route('portal.bus') }}" class="block bg-white rounded-lg shadow-sm p-4 hover:ring-2 ring-indigo-200">
            <span class="font-medium">School bus</span><span class="block text-sm text-gray-600">See where the bus is during the trip, and when your child boarded and was dropped off.</span>
        </a>
    @endif

    @if ($messages->isNotEmpty())
        <section class="bg-white rounded-lg shadow-sm p-4" data-tour="school-messages">
            <h2 class="font-medium mb-2">Recent messages from the school</h2>
            <ul class="space-y-2 text-sm">@foreach ($messages as $msg)<li><span class="text-gray-500 text-xs">{{ $msg->sent_at?->format('j M') }}</span> {{ $msg->body }}</li>@endforeach</ul>
        </section>
    @endif
</x-portal>
