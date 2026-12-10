@php($a = $application)
@php($tz = config('figureedu.timezone'))
@php($open = in_array($a->status, \App\Models\Application::OPEN, true))
<x-page :title="$a->fullName().' · '.$a->number" width="max-w-5xl">
    <x-slot name="actions"><x-button-link :href="route('admissions.index')">All applications</x-button-link></x-slot>
    <x-input-error :messages="$errors->get('action')" />
    <p class="text-sm"><span class="rounded-full bg-indigo-100 px-2 py-0.5 text-indigo-800">{{ \App\Models\Application::STATUSES[$a->status] }}</span>
        @if ($a->accepted_at) <span class="ml-2 text-green-700">Parent accepted the offer on {{ $a->accepted_at->format('j M Y') }}</span>@endif
        @if ($a->student) · <a class="text-indigo-700 underline" href="{{ route('students.show', $a->student) }}">Student record {{ $a->student->admission_no }}</a>@endif</p>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="The child">
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <dt class="text-gray-500">Name</dt><dd>{{ $a->fullName() }} {{ $a->other_names }}</dd>
                <dt class="text-gray-500">Sex</dt><dd>{{ ucfirst($a->gender) }}</dd>
                <dt class="text-gray-500">Date of birth</dt><dd>{{ $a->date_of_birth->format('j M Y') }} (age {{ $a->ageOn() }})</dd>
                <dt class="text-gray-500">Applying for</dt><dd>{{ $a->schoolClass->name }}</dd>
                <dt class="text-gray-500">Previous school</dt><dd>{{ $a->previous_school ?: '—' }}</dd>
                <dt class="text-gray-500">Medical</dt><dd>{{ $a->medical_notes ?: '—' }}</dd>
                <dt class="text-gray-500">Notes</dt><dd>{{ $a->applicant_notes ?: '—' }}</dd>
            </dl>
            @if ($a->documents)
                <p class="mt-3 text-sm font-medium">Documents</p>
                <ul class="text-sm">@foreach ($a->documents as $i => $d)<li><a class="text-indigo-700 underline" href="{{ route('admissions.document', [$a, $i]) }}">{{ $d['name'] }}</a></li>@endforeach</ul>
            @endif
        </x-card>
        <x-card title="Parent">
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <dt class="text-gray-500">Name</dt><dd>{{ $a->parent_name }} ({{ $a->relationship }})</dd>
                <dt class="text-gray-500">Phone</dt><dd><a class="underline" href="tel:{{ $a->parent_phone }}">{{ \App\Support\Phone::local($a->parent_phone) }}</a></dd>
                <dt class="text-gray-500">Email</dt><dd>{{ $a->parent_email ?: '—' }}</dd>
                <dt class="text-gray-500">Address</dt><dd>{{ $a->address ?: '—' }}</dd>
                <dt class="text-gray-500">Form fee</dt><dd>{{ $a->fee_kobo ? \App\Support\Money::format($a->fee_kobo).($a->fee_paid_at ? ' paid ('.$a->fee_method.') '.$a->fee_paid_at->format('j M') : ' not paid') : 'Free' }}</dd>
            </dl>
            @if ($siblings->isNotEmpty())
                <p class="mt-3 rounded-md bg-sky-50 p-2 text-sm text-sky-900">Already has {{ $siblings->count() }} child(ren) here: {{ $siblings->map->fullName()->join(', ') }}. They will share one parent login.</p>
            @endif
        </x-card>
    </div>

    @if ($open)
        @if ($a->status === 'pending_fee')
            <x-card title="Form fee paid at the school">
                <form method="POST" action="{{ route('admissions.act', $a) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="action" value="fee">
                    <x-select name="fee_method" label="How" :options="['cash' => 'Cash', 'transfer' => 'Bank transfer', 'pos' => 'POS', 'waived' => 'Waived']" />
                    <x-primary-button>Record fee</x-primary-button>
                </form>
            </x-card>
        @else
            <div class="grid gap-6 lg:grid-cols-2">
                <x-card title="Entrance test or interview" :subtitle="$a->test_at ? 'Booked for '.$a->test_at->timezone($tz)->format('l j M, g:ia').' at '.$a->test_venue : null">
                    <form method="POST" action="{{ route('admissions.act', $a) }}" class="grid gap-3 sm:grid-cols-2 items-end">@csrf<input type="hidden" name="action" value="test">
                        <x-field name="test_at" label="Date and time" type="datetime-local" :value="$a->test_at?->timezone($tz)->format('Y-m-d\TH:i')" required />
                        <x-field name="test_venue" label="Venue" :value="$a->test_venue ?? 'School hall'" required />
                        <div><x-primary-button>{{ $a->test_at ? 'Rebook and tell the parent' : 'Book and tell the parent' }}</x-primary-button></div>
                    </form>
                    <form method="POST" action="{{ route('admissions.act', $a) }}" class="mt-4 grid gap-3">@csrf<input type="hidden" name="action" value="assess">
                        <x-field name="test_score" label="Test score (%)" type="number" step="0.5" :value="$a->test_score" />
                        <x-field name="assessment_notes" label="Interview and assessment notes" type="textarea" :value="$a->assessment_notes" />
                        <div><x-secondary-button type="submit">Save assessment</x-secondary-button></div>
                    </form>
                </x-card>
                <x-card title="Decision">
                    <form method="POST" action="{{ route('admissions.act', $a) }}" class="grid gap-3">@csrf<input type="hidden" name="action" value="offer">
                        <x-select name="offer_class_arm_id" label="Offer a place in" :options="$arms" :value="$a->offer_class_arm_id" required />
                        <x-field name="offer_expires_on" label="Accept by (optional)" type="date" :value="$a->offer_expires_on?->toDateString() ?? now()->addWeeks(2)->toDateString()" />
                        <x-field name="decision_note" label="Note in the offer letter (optional)" type="textarea" :value="$a->decision_note" />
                        <div><x-primary-button>{{ $a->status === 'offered' ? 'Update the offer' : 'Make an offer' }}</x-primary-button></div>
                    </form>
                    <div class="mt-4 flex flex-wrap gap-3 border-t pt-4">
                        <form method="POST" action="{{ route('admissions.act', $a) }}" onsubmit="return confirm('Tell the parent the child has not been offered a place?')">@csrf<input type="hidden" name="action" value="reject"><x-danger-button>Not offered</x-danger-button></form>
                        <form method="POST" action="{{ route('admissions.act', $a) }}">@csrf<input type="hidden" name="action" value="withdraw"><x-secondary-button type="submit">Parent withdrew</x-secondary-button></form>
                    </div>
                </x-card>
            </div>
            @if ($a->status === 'offered')
                @can('students.manage')
                    <x-card title="Admit" subtitle="Creates the student in {{ $a->offerArm->label() }}, links the parent by phone (siblings share a login), raises this term's invoice from the class fees and sends the parent their sign-in.">
                        <form method="POST" action="{{ route('admissions.act', $a) }}">@csrf<input type="hidden" name="action" value="admit"><x-primary-button>Admit {{ $a->first_name }}</x-primary-button></form>
                        <a class="mt-2 inline-block text-sm text-indigo-700 underline" href="{{ \Illuminate\Support\Facades\URL::signedRoute('apply.offer', ['application' => $a]) }}" target="_blank">See the offer letter</a>
                    </x-card>
                @endcan
            @endif
        @endif
    @else
        <x-card><p class="text-sm">Decided {{ $a->decided_at?->format('j M Y') }}{{ $a->decider ? ' by '.$a->decider->name : '' }}. {{ $a->decision_note }}</p></x-card>
    @endif
</x-page>
