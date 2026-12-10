@php($n = fn ($k) => \App\Support\Money::naira((int) $k))
@php($rows = array_pad(old('allowances', collect($pay->allowances ?? [])->map(fn ($a) => ['name' => $a['name'], 'amount' => $n($a['kobo'])])->all()), 5, ['name' => '', 'amount' => '']))
<x-page :title="'Salary: '.$member->fullName()" width="max-w-3xl">
    @include('payroll._nav')
    <form method="POST" action="{{ route('payroll.salary.update', $member) }}" class="space-y-6">@csrf @method('PUT')
        <x-card title="Monthly pay">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="basic" label="Basic salary (₦ a month)" :value="$pay->basic_kobo ? $n($pay->basic_kobo) : ''" required inputmode="decimal" />
            </div>
            <p class="mt-4 text-sm font-medium text-gray-700">Allowances (₦ a month)</p>
            <div class="mt-2 space-y-2">
                @foreach ($rows as $i => $a)
                    <div class="grid grid-cols-2 gap-2">
                        <x-text-input name="allowances[{{ $i }}][name]" :value="$a['name']" placeholder="e.g. Housing, Transport, Responsibility" aria-label="Allowance name" />
                        <x-text-input name="allowances[{{ $i }}][amount]" :value="$a['amount']" placeholder="Amount" inputmode="decimal" aria-label="Allowance amount" />
                    </div>
                @endforeach
            </div>
            <div class="mt-4 flex flex-wrap gap-6 text-sm">
                <label class="inline-flex items-center gap-2"><input type="hidden" name="pension" value="0"><input type="checkbox" name="pension" value="1" class="rounded border-gray-300" @checked(old('pension', $pay->pension))> Deduct pension</label>
                <label class="inline-flex items-center gap-2"><input type="hidden" name="paye" value="0"><input type="checkbox" name="paye" value="1" class="rounded border-gray-300" @checked(old('paye', $pay->paye))> Deduct PAYE tax</label>
            </div>
        </x-card>
        @can('staff.bank')
            <x-card title="Bank details" subtitle="Stored encrypted. Only the proprietor, bursar and finance manager can see them.">
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-field name="bank_name" label="Bank" :value="$pay->bank_name" />
                    <x-field name="account_number" label="Account number (10 digits)" :value="$pay->account_number" inputmode="numeric" maxlength="10" />
                    <x-field name="account_name" label="Account name" :value="$pay->account_name" />
                </div>
            </x-card>
        @endcan
        <x-primary-button>Save salary</x-primary-button>
    </form>
</x-page>
