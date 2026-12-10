@php($m = fn ($k) => \App\Support\Money::format($k))
<x-portal title="School store">
    @if ($children->isEmpty())
        <p class="bg-white rounded-lg p-4 text-sm">No children are linked to this phone number.</p>
    @else
        @if ($children->count() > 1)
            <nav class="flex flex-wrap gap-2 text-sm">
                @foreach ($children as $c)
                    <a href="{{ route('portal.store', ['child' => $c->ulid]) }}" class="rounded-full px-3 py-1 {{ $c->id === $child->id ? 'bg-indigo-700 text-white' : 'bg-white shadow-sm' }}">{{ $c->first_name }}</a>
                @endforeach
            </nav>
        @endif

        <form method="POST" action="{{ route('portal.store.checkout') }}" x-data="{ cart: {}, prices: {}, total() { return Object.keys(this.cart).reduce((s, k) => s + (parseInt(this.cart[k]) || 0) * this.prices[k], 0) } }" class="space-y-4">
            @csrf
            <input type="hidden" name="child" value="{{ $child->ulid }}">
            @foreach (['For '.$child->first_name.'\'s class ('.($child->currentEnrollment?->classArm?->schoolClass?->name ?? 'class not set').')' => $listed] + $others->all() as $heading => $group)
                @if (count($group))
                    <section class="bg-white rounded-lg shadow-sm p-4">
                        <h2 class="font-medium mb-2">{{ $heading }}</h2>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($group as $item)
                                @foreach ($item->variants as $v)
                                    <li class="flex items-center justify-between gap-3 py-2 text-sm" x-init="prices['{{ $v->ulid }}'] = {{ $v->price_kobo }}">
                                        <span>{{ $item->name }}{{ $v->label !== 'Standard' ? ' · '.$v->label : '' }}
                                            @if ($b = $bookList->get($item->id))<span class="block text-xs text-gray-500">{{ $b->is_required ? 'Required' : 'Optional' }}{{ $b->quantity > 1 ? ', '.$b->quantity.' copies' : '' }}</span>@endif
                                            <span class="block text-xs {{ $v->available() ? 'text-gray-500' : 'text-red-700' }}">{{ $m($v->price_kobo) }} · {{ $v->available() ? 'In stock' : 'Out of stock' }}</span></span>
                                        <input type="number" min="0" max="{{ min(50, $v->available()) }}" name="lines[{{ $v->ulid }}]" x-model="cart['{{ $v->ulid }}']" placeholder="0" aria-label="Quantity of {{ $item->name }} {{ $v->label }}"
                                            class="w-16 rounded-md border-gray-300 text-sm" @disabled(! $v->available())>
                                    </li>
                                @endforeach
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach

            <section class="bg-white rounded-lg shadow-sm p-4 space-y-3 sticky bottom-2">
                <p class="font-medium">Total: <span x-text="'₦' + (total() / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })"></span></p>
                <fieldset class="space-y-1 text-sm"><legend class="sr-only">How to pay</legend>
                    @if ($online)<label class="flex items-center gap-2"><input type="radio" name="method" value="paystack" checked> Pay now by card or transfer</label>@endif
                    <label class="flex items-center gap-2"><input type="radio" name="method" value="cash" @checked(! $online)> Pay at the school store when collecting (held for 7 days)</label>
                    <label class="flex items-center gap-2"><input type="radio" name="method" value="invoice"> Add to my school fees (the bursar approves)</label>
                </fieldset>
                <button class="w-full rounded-md px-4 py-2 font-medium text-white" style="background: var(--brand, #4f46e5)" :disabled="total() === 0">Place order</button>
            </section>
        </form>
    @endif

    @if ($orders->isNotEmpty())
        <section class="bg-white rounded-lg shadow-sm p-4">
            <h2 class="font-medium mb-2">My orders</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($orders as $o)
                    <li class="py-2"><a href="{{ route('portal.store.order', $o) }}" class="flex justify-between"><span>{{ $o->number }} · {{ $o->student?->first_name }}<span class="block text-xs text-gray-500">{{ $o->statusLabel() }}</span></span><span>{{ $m($o->total_kobo) }} ›</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-portal>
