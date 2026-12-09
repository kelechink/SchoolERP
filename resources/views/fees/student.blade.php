@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page :title="'Fees: '.$student->fullName()" width="max-w-6xl">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('students.show', $student)">Student profile</x-button-link></x-slot>

    <x-card>
        <p class="text-lg">{{ $balance > 0 ? 'Owing' : ($balance < 0 ? 'In credit' : 'Fully paid') }}:
            <strong class="{{ $balance > 0 ? 'text-red-700' : 'text-green-700' }}">{{ $m(abs($balance)) }}</strong></p>
        @if ($student->dedicatedAccount?->account_number)
            <p class="text-sm mt-1">Dedicated account: {{ $student->dedicatedAccount->bank_name }} {{ $student->dedicatedAccount->account_number }} ({{ $student->dedicatedAccount->account_name }}). Transfers to it are recorded automatically.</p>
        @elseif (auth()->user()->can('fees.manage') && $currentSchool->hasModule('online_payments'))
            <form method="POST" action="{{ route('fees.students.dedicated', $student) }}" class="mt-2">@csrf<x-secondary-button type="submit">Create dedicated bank account</x-secondary-button></form>
        @endif
    </x-card>

    <x-table :headers="['Invoice', 'Term', 'Total', 'Paid', 'Balance', 'Status']">
        @forelse ($student->invoices as $inv)
            <tr>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('fees.invoices.show', $inv) }}">{{ $inv->number }}</a></td>
                <td class="p-3">{{ $inv->term->label() }}</td>
                <td class="p-3 text-right">{{ $m($inv->totalKobo() - $inv->discountKobo()) }}</td>
                <td class="p-3 text-right">{{ $m($inv->paidKobo()) }}</td>
                <td class="p-3 text-right">{{ $inv->status === 'open' ? $m($inv->balanceKobo()) : '–' }}</td>
                <td class="p-3">{{ ucfirst($inv->status) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No invoices yet.</td></tr>
        @endforelse
    </x-table>

    <div class="grid lg:grid-cols-2 gap-6">
        @can('payments.record')
            <x-card title="Record a payment" subtitle="Cash, transfer, POS or bank deposit. Large amounts need approval by a second person.">
                <form method="POST" action="{{ route('fees.payments.store', $student) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <x-field name="amount" label="Amount (₦)" required inputmode="decimal" />
                        <x-select name="method" label="Method" :options="$methods" />
                        <x-field name="paid_at" label="Date paid" type="date" :value="today()->toDateString()" required />
                        <x-field name="payer_name" label="Paid by" />
                    </div>
                    <x-field name="note" label="Note (teller or transfer reference)" />
                    <div><x-input-label for="evidence" value="Evidence (photo or PDF of teller/transfer)" /><input id="evidence" type="file" name="evidence" accept="image/*,application/pdf" class="mt-1 text-sm"><x-input-error :messages="$errors->get('evidence')" /></div>
                    <x-primary-button>Record payment</x-primary-button>
                </form>
            </x-card>
        @endcan

        @can('fees.manage')
            <x-card title="Discounts and optional items" subtitle="Used when the next invoice is raised.">
                <form method="POST" action="{{ route('fees.students.extras', $student) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <fieldset><legend class="text-sm font-medium">Discounts</legend>
                        @forelse ($discounts as $d)
                            <label class="block text-sm"><input type="checkbox" name="discounts[]" value="{{ $d->id }}" @checked($student->discounts->contains($d))> {{ $d->name }} ({{ $d->describe() }})</label>
                        @empty <p class="text-sm text-gray-500">None set up.</p> @endforelse
                    </fieldset>
                    <fieldset><legend class="text-sm font-medium">Optional items</legend>
                        @forelse ($optionalItems as $i)
                            <label class="block text-sm"><input type="checkbox" name="optional[]" value="{{ $i->id }}" @checked($student->optionalFees->contains($i))> {{ $i->name }}</label>
                        @empty <p class="text-sm text-gray-500">None set up.</p> @endforelse
                    </fieldset>
                    <x-primary-button>Save</x-primary-button>
                </form>
            </x-card>
        @endcan
    </div>

    <x-card title="Payments">
        <x-table :headers="['Date', 'Amount', 'Method', 'Status', 'Receipt']">
            @forelse ($payments as $p)
                <tr>
                    <td class="p-3">{{ $p->paid_at?->format('j M Y') }}</td>
                    <td class="p-3 text-right">{{ $m($p->amount_kobo) }}</td>
                    <td class="p-3">{{ \App\Models\Payment::METHODS[$p->method] ?? $p->method }}</td>
                    <td class="p-3">{{ str_replace('_', ' ', ucfirst($p->status)) }}@if ($p->rejection_reason): {{ $p->rejection_reason }}@endif</td>
                    <td class="p-3">@if ($p->isSuccessful())<a class="text-indigo-700 underline" href="{{ route('fees.payments.receipt', $p) }}">{{ $p->receipt_no }}</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-3 text-gray-500">No payments yet.</td></tr>
            @endforelse
        </x-table>
    </x-card>
</x-page>
