<?php

namespace App\Services\Inventory;

use App\Models\AcademicSession;
use App\Models\ClassBookList;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\ItemVariant;
use App\Models\SchoolClass;
use App\Models\StockDelivery;
use App\Models\StockMovement;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\Term;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The proprietor's inventory view. Each view returns sections of
 * headings and rows; a cell is plain text or ['v' => text, 'url' => link]
 * so every number can open the transactions behind it. The same sections
 * are used for the screen, Excel and PDF.
 */
class InventoryReports
{
    public const VIEWS = [
        'stock' => 'Stock on hand', 'books' => 'Book availability', 'value' => 'Inventory value', 'purchases' => 'Purchases',
        'sales' => 'Sales and collections', 'profit' => 'Profit', 'usage' => 'Usage', 'losses' => 'Losses', 'alerts' => 'Alerts',
    ];

    public const SLOW_DAYS = 60;

    public const UNCOLLECTED_DAYS = 14;

    private ?int $category = null;

    private ?int $class = null;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    /** @param array{category?: ?int, class?: ?int, from?: ?string, to?: ?string} $filters */
    public function __construct(array $filters = [])
    {
        $term = Term::current();
        $tz = config('figureedu.timezone');
        $this->category = ($filters['category'] ?? null) ?: null;
        $this->class = ($filters['class'] ?? null) ?: null;
        $this->from = CarbonImmutable::parse($filters['from'] ?? null ?: ($term?->starts_on ?? today()->subDays(30)), $tz)->startOfDay();
        $this->to = CarbonImmutable::parse($filters['to'] ?? null ?: today(), $tz)->endOfDay();
    }

    /** @return array{from: string, to: string} */
    public function range(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    /** @return list<array{title: string, headings: list<string>, rows: list<list<mixed>>, note?: string}> */
    public function view(string $view): array
    {
        return match ($view) {
            'books' => $this->books(), 'value' => $this->value(), 'purchases' => $this->purchases(), 'sales' => $this->sales(),
            'profit' => $this->profit(), 'usage' => $this->usage(), 'losses' => $this->losses(), 'alerts' => $this->alerts(),
            default => $this->stock(),
        };
    }

    private function link(string|int $text, array $query, string $route = 'inventory.movements'): array
    {
        return ['v' => (string) $text, 'url' => route($route, array_filter($query + $this->range(), fn ($v) => $v !== null))];
    }

    private function m(int $kobo): string
    {
        return Money::format($kobo);
    }

    /** @return Collection<int, ItemVariant> */
    private function variants(): Collection
    {
        $q = ItemVariant::with('item.category', 'schoolClass')->where('is_active', true)
            ->whereHas('item', fn ($i) => $i->where('is_active', true)->when($this->category, fn ($c) => $c->where('inventory_category_id', $this->category)));
        if ($this->class) {
            $items = ClassBookList::where('school_class_id', $this->class)->pluck('inventory_item_id');
            $q->where(fn ($w) => $w->where('school_class_id', $this->class)->orWhereIn('inventory_item_id', $items));
        }

        return $q->get()->sortBy(fn ($v) => $v->item->category->sort.'|'.$v->item->name.'|'.$v->label)->values();
    }

    private function stock(): array
    {
        $status = ['in' => 'In stock', 'low' => 'Low', 'out' => 'Out'];

        return [[
            'title' => 'Stock on hand',
            'headings' => ['Item', 'Variant', 'SKU', 'Category', 'On hand', 'Held for orders', 'Available', 'Reorder level', 'Location', 'Status'],
            'rows' => $this->variants()->map(fn (ItemVariant $v) => [
                $v->item->name, $v->label, $v->sku ?? '', $v->item->category->name,
                $this->link($v->on_hand, ['variant' => $v->ulid, 'from' => null, 'to' => null]),
                $v->reserved ? $this->link($v->reserved, ['variant' => $v->ulid, 'status' => 'holding'], 'store.orders') : 0,
                $v->available(), $v->reorder_level, $v->location ?? '', $status[$v->stockStatus()],
            ])->all(),
        ]];
    }

    /** Each class's list for the current term against stock. */
    public function bookRows(?Term $term = null): Collection
    {
        $term ??= Term::current();
        if (! $term) {
            return collect();
        }
        $session = $term->academic_session_id;
        $lists = ClassBookList::with('item.variants', 'schoolClass')->where('term_id', $term->id)
            ->when($this->class, fn ($q) => $q->where('school_class_id', $this->class))->get();

        return $lists->map(function (ClassBookList $entry) use ($term, $session) {
            $studentIds = Enrollment::where('academic_session_id', $session)
                ->whereHas('classArm', fn ($a) => $a->where('school_class_id', $entry->school_class_id))->pluck('student_id');
            $variantIds = $entry->item->variants->filter(fn ($v) => ! $v->school_class_id || $v->school_class_id === $entry->school_class_id)->pluck('id');
            $bought = (int) StoreOrderItem::whereIn('item_variant_id', $variantIds)
                ->whereHas('order', fn ($o) => $o->whereIn('student_id', $studentIds)->where('term_id', $term->id)->whereNotIn('status', ['cancelled', 'refunded']))
                ->sum('quantity');
            $need = max(0, $studentIds->count() * $entry->quantity - $bought);
            $available = (int) $entry->item->variants->whereIn('id', $variantIds)->sum(fn ($v) => $v->available());

            return ['class' => $entry->schoolClass, 'item' => $entry->item, 'required' => $entry->is_required, 'students' => $studentIds->count(),
                'per_student' => $entry->quantity, 'held' => (int) $entry->item->variants->whereIn('id', $variantIds)->sum('on_hand'),
                'available' => $available, 'bought' => $bought, 'need' => $need, 'shortfall' => max(0, $need - $available)];
        })->sortBy(fn ($r) => str_pad((string) $r['class']->level, 3, '0', STR_PAD_LEFT).'|'.$r['item']->name)->values();
    }

    private function books(): array
    {
        return [[
            'title' => 'Book availability, '.(Term::current()?->label() ?? 'current term'),
            'headings' => ['Class', 'Title', 'Required', 'Students', 'Copies held', 'Bought by students', 'Students still need', 'Shortfall to order'],
            'rows' => $this->bookRows()->map(fn ($r) => [
                $r['class']->name, $r['item']->name, $r['required'] ? 'Yes' : 'Optional', $r['students'], $r['held'], $r['bought'], $r['need'], $r['shortfall'],
            ])->all(),
            'note' => 'Students still need = students in the class × copies each, less what they have ordered this term.',
        ]];
    }

    private function value(): array
    {
        $byCategory = $this->variants()->groupBy(fn ($v) => $v->item->category->name);
        $rows = $byCategory->map(fn ($vs, $name) => [
            $name, $vs->sum('on_hand'), $this->m($vs->sum(fn ($v) => $v->on_hand * $v->unit_cost_kobo)),
            $this->m($vs->sum(fn ($v) => $v->on_hand * $v->price_kobo)), $this->m($vs->sum(fn ($v) => $v->on_hand * ($v->price_kobo - $v->unit_cost_kobo))),
        ])->values()->all();
        $all = $byCategory->flatten();
        $rows[] = ['Total', $all->sum('on_hand'), $this->m($all->sum(fn ($v) => $v->on_hand * $v->unit_cost_kobo)),
            $this->m($all->sum(fn ($v) => $v->on_hand * $v->price_kobo)), $this->m($all->sum(fn ($v) => $v->on_hand * ($v->price_kobo - $v->unit_cost_kobo)))];

        return [[
            'title' => 'Inventory value',
            'headings' => ['Category', 'Units', 'Value at cost', 'Value at selling price', 'Potential profit'],
            'rows' => $rows,
        ]];
    }

    private function purchases(): array
    {
        $deliveries = StockDelivery::with('supplier', 'receiver')->whereBetween('received_on', [$this->from->toDateString(), $this->to->toDateString()])
            ->latest('received_on')->get();
        $owed = StockDelivery::with('supplier')->whereColumn('paid_kobo', '<', 'total_cost_kobo')->get()
            ->groupBy(fn ($d) => $d->supplier?->name ?? 'No supplier');

        return [
            [
                'title' => 'Deliveries received',
                'headings' => ['Date', 'Supplier', 'Invoice', 'Cost', 'Paid', 'Still owed', 'Received by'],
                'rows' => $deliveries->map(fn (StockDelivery $d) => [
                    $d->received_on->format('j M Y'), $d->supplier?->name ?? '–', $d->invoice_no ?? '',
                    $this->link($this->m($d->total_cost_kobo), ['delivery' => $d->ulid, 'from' => null, 'to' => null]),
                    $this->m($d->paid_kobo), $this->m($d->owedKobo()), $d->receiver?->name,
                ])->all(),
            ],
            [
                'title' => 'Owed to suppliers (all dates)',
                'headings' => ['Supplier', 'Deliveries', 'Owed'],
                'rows' => $owed->map(fn ($ds, $name) => [$name, $ds->count(), $this->m($ds->sum(fn ($d) => $d->owedKobo()))])->values()->all(),
            ],
        ];
    }

    private function movementsIn(array $types): Collection
    {
        return StockMovement::with('variant.item.category')->whereIn('type', $types)->whereBetween('created_at', [$this->from->utc(), $this->to->utc()])
            ->whereHas('variant.item', fn ($i) => $i->when($this->category, fn ($c) => $c->where('inventory_category_id', $this->category)))
            ->get();
    }

    private function sales(): array
    {
        $sales = $this->movementsIn(['sale'])->groupBy('item_variant_id');
        $uncollected = StoreOrder::with('student')->uncollected()->orderBy('paid_at')->get();
        $cash = StoreOrder::with('recorder')->whereIn('payment_method', ['cash', 'pos', 'transfer'])->whereNotNull('paid_at')
            ->whereNotIn('status', ['refunded'])->whereBetween('paid_at', [$this->from->utc(), $this->to->utc()])->get()
            ->groupBy(fn ($o) => $o->paid_at->timezone(config('figureedu.timezone'))->toDateString().'|'.$o->payment_recorded_by);

        return [
            [
                'title' => 'Items sold (handed over)',
                'headings' => ['Item', 'Units', 'Revenue'],
                'rows' => $sales->map(fn ($ms) => [
                    $ms->first()->variant->name(), $this->link(-$ms->sum('quantity'), ['variant' => $ms->first()->variant->ulid, 'type' => 'sale']),
                    $this->m($ms->sum(fn ($m) => -$m->quantity * $m->unit_price_kobo)),
                ])->sortBy(0)->values()->all(),
            ],
            [
                'title' => 'Paid but not yet collected',
                'headings' => ['Order', 'Student', 'Paid', 'Amount', 'Status'],
                'rows' => $uncollected->map(fn (StoreOrder $o) => [
                    ['v' => $o->number, 'url' => route('store.orders.show', $o)], $o->student?->fullName() ?? '–',
                    $o->paid_at->format('j M'), $this->m($o->total_kobo), $o->statusLabel(),
                ])->all(),
            ],
            [
                'title' => 'Payments taken at the store, by storekeeper and day',
                'headings' => ['Day', 'Storekeeper', 'Cash', 'POS', 'Transfer'],
                'rows' => $cash->map(fn ($os, $key) => [
                    CarbonImmutable::parse(explode('|', $key)[0])->format('D j M'),
                    $os->first()->recorder?->name ?? '–',
                    $this->m($os->where('payment_method', 'cash')->sum('total_kobo')), $this->m($os->where('payment_method', 'pos')->sum('total_kobo')),
                    $this->m($os->where('payment_method', 'transfer')->sum('total_kobo')),
                ])->values()->all(),
            ],
        ];
    }

    private function profit(): array
    {
        $sales = $this->movementsIn(['sale']);
        $returns = $this->movementsIn(['return']);
        $row = fn (string $name, Collection $ms) => [
            $name, -$ms->sum('quantity'), $this->m($ms->sum(fn ($m) => -$m->quantity * $m->unit_price_kobo)),
            $this->m($ms->sum(fn ($m) => -$m->quantity * $m->unit_cost_kobo)), $this->m($ms->sum(fn ($m) => -$m->quantity * ($m->unit_price_kobo - $m->unit_cost_kobo))),
        ];
        $headings = ['', 'Units', 'Revenue', 'Cost of goods sold', 'Gross profit'];

        return [
            ['title' => 'Profit by item', 'headings' => array_replace($headings, [0 => 'Item']),
                'rows' => $sales->groupBy('item_variant_id')->map(fn ($ms) => $row($ms->first()->variant->name(), $ms))->sortBy(0)->values()->all()],
            ['title' => 'Profit by category', 'headings' => array_replace($headings, [0 => 'Category']),
                'rows' => array_merge($sales->groupBy(fn ($m) => $m->variant->item->category->name)->map(fn ($ms, $name) => $row($name, $ms))->values()->all(),
                    [$row('Total', $sales)])],
            ['title' => 'Profit by term', 'headings' => array_replace($headings, [0 => 'Term']), 'rows' => $this->profitByTerm($row)],
            ...($returns->isNotEmpty() ? [['title' => 'Returned after refunds', 'headings' => ['Item', 'Units'],
                'rows' => $returns->groupBy('item_variant_id')->map(fn ($ms) => [$ms->first()->variant->name(), $ms->sum('quantity')])->values()->all()]] : []),
        ];
    }

    private function profitByTerm(callable $row): array
    {
        $session = AcademicSession::current();
        if (! $session) {
            return [];
        }

        return Term::where('academic_session_id', $session->id)->orderBy('number')->get()->map(function (Term $t) use ($row) {
            $ms = StockMovement::where('type', 'sale')->whereBetween('created_at', [$t->starts_on->copy()->startOfDay(), ($t->ends_on ?? today())->copy()->endOfDay()])->get();

            return $row($t->name, $ms);
        })->all();
    }

    private function usage(): array
    {
        $issues = $this->movementsIn(['issue']);
        $departments = Department::pluck('name', 'id');

        return [
            ['title' => 'Issued to departments', 'headings' => ['Department', 'Units', 'Cost'],
                'rows' => $issues->groupBy(fn ($m) => $m->department_id ?? 0)->map(fn ($ms, $id) => [
                    $departments[$id] ?? 'Individual staff', $this->link(-$ms->sum('quantity'), ['type' => 'issue', 'department' => $id ?: null]),
                    $this->m($ms->sum(fn ($m) => -$m->quantity * $m->unit_cost_kobo)),
                ])->values()->all()],
            ['title' => 'By item', 'headings' => ['Item', 'Units', 'Cost'],
                'rows' => $issues->groupBy('item_variant_id')->map(fn ($ms) => [
                    $ms->first()->variant->name(), -$ms->sum('quantity'), $this->m($ms->sum(fn ($m) => -$m->quantity * $m->unit_cost_kobo)),
                ])->values()->all()],
        ];
    }

    private function losses(): array
    {
        $users = User::pluck('name', 'id');

        return [[
            'title' => 'Damages, write-offs and stocktake differences',
            'headings' => ['Date', 'Item', 'Type', 'Units', 'Cost', 'Reason', 'Recorded by'],
            'rows' => $this->movementsIn(StockMovement::LOSSES)->sortByDesc('created_at')->map(fn (StockMovement $m) => [
                $m->created_at->timezone(config('figureedu.timezone'))->format('j M Y'), $m->variant->name(), StockMovement::TYPES[$m->type],
                $m->quantity, $this->m(abs($m->quantity) * $m->unit_cost_kobo * ($m->quantity < 0 ? 1 : -1)), $m->reason ?? '', $users[$m->user_id] ?? '',
            ])->values()->all(),
            'note' => 'A stocktake gain shows as a negative cost.',
        ]];
    }

    /** @return array{low: Collection, out: Collection, before_resumption: Collection, slow: Collection, uncollected: Collection} */
    public function alertData(): array
    {
        $variants = $this->variants();
        $soldSince = StockMovement::where('type', 'sale')->where('created_at', '>=', now()->subDays(self::SLOW_DAYS))->distinct()->pluck('item_variant_id');
        $next = Term::current()?->following();

        return [
            'low' => $variants->filter(fn ($v) => $v->stockStatus() === 'low')->values(),
            'out' => $variants->filter(fn ($v) => $v->stockStatus() === 'out')->values(),
            'before_resumption' => $next ? $this->bookRows($next)->where('shortfall', '>', 0)->values() : collect(),
            'slow' => $variants->filter(fn ($v) => $v->on_hand > 0 && ! $soldSince->contains($v->id) && $v->created_at->lt(now()->subDays(self::SLOW_DAYS)) && ! $v->item->category->is_consumable)->values(),
            'uncollected' => StoreOrder::with('student')->uncollected()->where('paid_at', '<', now()->subDays(self::UNCOLLECTED_DAYS))->orderBy('paid_at')->get(),
        ];
    }

    private function alerts(): array
    {
        $a = $this->alertData();
        $stockRow = fn (ItemVariant $v) => [$this->link($v->name(), ['variant' => $v->ulid, 'from' => null, 'to' => null]), $v->on_hand, $v->reorder_level, $v->location ?? ''];

        return [
            ['title' => 'Low stock', 'headings' => ['Item', 'On hand', 'Reorder level', 'Location'], 'rows' => $a['low']->map($stockRow)->all()],
            ['title' => 'Out of stock', 'headings' => ['Item', 'On hand', 'Reorder level', 'Location'], 'rows' => $a['out']->map($stockRow)->all()],
            ['title' => 'Short for next term\'s book lists', 'headings' => ['Class', 'Title', 'Students still need', 'Available', 'Shortfall'],
                'rows' => $a['before_resumption']->map(fn ($r) => [$r['class']->name, $r['item']->name, $r['need'], $r['available'], $r['shortfall']])->all()],
            ['title' => 'Slow movers (nothing sold in '.self::SLOW_DAYS.' days)', 'headings' => ['Item', 'On hand', 'Reorder level', 'Location'], 'rows' => $a['slow']->map($stockRow)->all()],
            ['title' => 'Paid orders not collected after '.self::UNCOLLECTED_DAYS.' days', 'headings' => ['Order', 'Student', 'Paid', 'Amount'],
                'rows' => $a['uncollected']->map(fn (StoreOrder $o) => [['v' => $o->number, 'url' => route('store.orders.show', $o)], $o->student?->fullName() ?? '–',
                    $o->paid_at->format('j M Y'), $this->m($o->total_kobo)])->all()],
        ];
    }

    /** Classes for the filter. */
    public static function classes(): Collection
    {
        return SchoolClass::orderBy('level')->pluck('name', 'id');
    }
}
