@php($naira = fn ($kobo) => rtrim(rtrim(number_format($kobo / 100, 2, '.', ''), '0'), '.'))
<x-page title="Plans catalogue" width="max-w-5xl">
    <p class="text-sm text-gray-600">Prices, which plan each module belongs to, add-on prices, the founding-school discount and messaging allowances. Changes apply to the next invoice run; existing invoices are not touched.</p>

    <form method="POST" action="{{ route('admin.catalogue.update') }}" class="space-y-6">
        @csrf @method('PUT')

        <section class="surface p-6">
            <h2 class="text-sm font-semibold text-gray-900">Plans</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach ($catalogue['plans'] as $key => $plan)
                    <div class="rounded-lg border border-gray-200 p-4 space-y-3">
                        <label class="block text-sm"><span class="text-gray-600">Name</span>
                            <input name="plans[{{ $key }}][name]" value="{{ old("plans.$key.name", $plan['name']) }}" class="input mt-1 w-full" required maxlength="40"></label>
                        <label class="block text-sm"><span class="text-gray-600">₦ per active student per term</span>
                            <input type="number" step="0.01" min="0" name="plans[{{ $key }}][price_naira]" value="{{ old("plans.$key.price_naira", $naira($plan['price_per_student_kobo'])) }}" class="input mt-1 w-full" required></label>
                        <p class="text-xs text-gray-500">{{ $schoolCounts[$key] ?? 0 }} {{ str('school')->plural($schoolCounts[$key] ?? 0) }} on this plan</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="block text-sm"><span class="text-gray-600">Founding-school discount on the plan (%)</span>
                    <input type="number" min="0" max="100" name="founding_discount_percent" value="{{ old('founding_discount_percent', $catalogue['founding_discount_percent']) }}" class="input mt-1 w-full" required></label>
                <label class="block text-sm"><span class="text-gray-600">Bus tracking add-on: ₦ per bus per term</span>
                    <input type="number" step="0.01" min="0" name="bus_per_term_naira" value="{{ old('bus_per_term_naira', $naira($catalogue['bus_per_term_kobo'])) }}" class="input mt-1 w-full" required></label>
            </div>
        </section>

        <section class="surface overflow-hidden">
            <div class="px-6 pt-5">
                <h2 class="text-sm font-semibold text-gray-900">Module switches</h2>
                <p class="text-xs text-gray-500">The lowest plan that includes each module. Add-ons are switched on per school.</p>
            </div>
            <table class="data-table mt-3 w-full">
                <thead><tr><th>Module</th>@foreach ($tiers as $tier)<th class="text-center">{{ $tier === 'addon' ? 'Add-on' : $catalogue['plans'][$tier]['name'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($catalogue['modules'] as $module => $tier)
                        <tr>
                            <td class="text-gray-900">{{ $moduleNames[$module] }}</td>
                            @foreach ($tiers as $t)
                                <td class="text-center"><input type="radio" name="modules[{{ $module }}]" value="{{ $t }}" @checked(old("modules.$module", $tier) === $t) aria-label="{{ $moduleNames[$module] }}: {{ $t }}" @disabled($t === 'addon' && in_array($module, ['setup', 'students', 'staff', 'results', 'fees'], true))></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <label class="flex items-center gap-2 border-t border-gray-100 px-6 py-4 text-sm text-gray-700">
                <input type="checkbox" name="apply_modules" value="1" class="rounded border-gray-300"> Also update the modules of every existing school to match its plan (add-ons are kept)
            </label>
        </section>

        <section class="surface p-6">
            <h2 class="text-sm font-semibold text-gray-900">Allowances and unit costs</h2>
            <p class="text-xs text-gray-500">Allowances are per active student per month. Usage and costs compares real use with these.</p>
            <table class="data-table mt-3 w-full">
                <thead><tr><th>Plan</th><th>SMS</th><th>WhatsApp (shared number)</th><th>AI replies</th></tr></thead>
                <tbody>
                    @foreach ($catalogue['plans'] as $key => $plan)
                        <tr>
                            <td>{{ $plan['name'] }}</td>
                            @foreach (['sms', 'whatsapp', 'ai'] as $k)
                                <td><input type="number" min="0" name="allowances[{{ $key }}][{{ $k }}]" value="{{ old("allowances.$key.$k", $catalogue['usage']['allowances'][$key][$k] ?? 0) }}" class="input w-24" required aria-label="{{ $plan['name'] }} {{ $k }} allowance"></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach (['sms' => '₦ per SMS', 'whatsapp' => '₦ per WhatsApp message', 'ai_per_1k_tokens' => '₦ per 1,000 AI tokens'] as $k => $label)
                    <label class="block text-sm"><span class="text-gray-600">{{ $label }}</span>
                        <input type="number" step="0.01" min="0" name="unit_costs[{{ $k }}]" value="{{ old("unit_costs.$k", $naira($catalogue['usage']['unit_costs_kobo'][$k])) }}" class="input mt-1 w-full" required></label>
                @endforeach
            </div>
        </section>

        <x-primary-button>Save catalogue</x-primary-button>
    </form>
</x-page>
