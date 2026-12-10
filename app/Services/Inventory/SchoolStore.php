<?php

namespace App\Services\Inventory;

use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\ItemVariant;
use App\Models\Pickup;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Fees\Sequence;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orders from the parent portal and the store counter. Stock is reserved
 * when an order is placed and leaves the shelf only when it is collected.
 * A pickup code works until everything on the order has been collected;
 * after that it is refused.
 */
class SchoolStore
{
    public const ONLINE_HOLD_MINUTES = 60;

    public const PICKUP_HOLD_DAYS = 7;

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private StockLedger $ledger, private Messenger $messenger, private CurrentSchool $current) {}

    /**
     * Place an order and reserve its stock.
     *
     * @param  array<int, int>  $lines  variant id => quantity
     * @param  string  $method  paystack (pay online), cash/pos/transfer (pay at pickup) or invoice (ask the bursar to add it to fees)
     */
    public function place(array $lines, string $method, ?Student $student, ?Guardian $guardian, ?User $placedBy, string $channel = 'portal'): StoreOrder
    {
        $lines = array_filter(array_map('intval', $lines), fn ($q) => $q > 0);
        throw_if($lines === [], new StockException('Choose at least one item.'));
        throw_unless(array_key_exists($method, StoreOrder::METHODS), new StockException('Choose how to pay.'));
        throw_if($method === 'invoice' && ! $student, new StockException('Choose the child the order is for.'));

        $variants = ItemVariant::with('item')->whereIn('id', array_keys($lines))->where('is_active', true)
            ->whereHas('item', fn ($q) => $q->where('is_active', true))->get()->keyBy('id');
        throw_if($variants->count() !== count($lines), new StockException('An item in your cart is no longer sold. Please check your cart.'));

        return DB::transaction(function () use ($lines, $method, $student, $guardian, $placedBy, $channel, $variants) {
            $order = StoreOrder::create([
                'number' => Sequence::next(StoreOrder::class, 'number', 'ORD'),
                'guardian_id' => $guardian?->id, 'student_id' => $student?->id, 'term_id' => Term::current()?->id,
                'placed_by' => $placedBy?->id, 'channel' => $channel,
                'status' => $method === 'paystack' ? 'pending' : 'reserved', 'payment_method' => $method,
                'total_kobo' => 0, 'pickup_code' => $this->newCode(),
                'reference' => $method === 'paystack' ? 'ST-'.Str::upper((string) Str::ulid()) : null,
                'reserved_until' => $method === 'paystack' ? now()->addMinutes(self::ONLINE_HOLD_MINUTES) : now()->addDays(self::PICKUP_HOLD_DAYS),
            ]);

            $total = 0;
            foreach ($lines as $variantId => $quantity) {
                throw_if($quantity > 50, new StockException('At most 50 of one item per order.'));
                $variant = $variants[$variantId];
                $this->ledger->reserve($variant, $quantity);
                $order->items()->create([
                    'item_variant_id' => $variant->id, 'description' => $variant->name(), 'quantity' => $quantity,
                    'unit_price_kobo' => $variant->price_kobo, 'unit_cost_kobo' => $variant->unit_cost_kobo,
                ]);
                $total += $variant->price_kobo * $quantity;
            }
            $order->update(['total_kobo' => $total]);

            if ($method === 'invoice') {
                $order->update(['payment_method' => 'invoice']);
                app(InventoryApprovals::class)->open('invoice', $placedBy, ['store_order_id' => $order->id, 'payload' => ['total_kobo' => $total]],
                    'Parent asked for the order to be added to the school fees invoice.');
            }

            return $order->load('items');
        });
    }

    /**
     * A sale at the store counter: paid there and then, handed over at once.
     *
     * @param  array<int, int>  $lines
     */
    public function counterSale(array $lines, string $method, ?Student $student, User $storekeeper): StoreOrder
    {
        throw_unless(in_array($method, ['cash', 'pos', 'transfer'], true), new StockException('Choose cash, POS or transfer.'));

        return DB::transaction(function () use ($lines, $method, $student, $storekeeper) {
            $order = $this->place($lines, $method, $student, null, $storekeeper, 'counter');
            $this->markPaid($order, $method, $storekeeper, notify: false);

            return $this->collect($order, $order->items->mapWithKeys(fn ($i) => [$i->id => $i->quantity])->all(), $storekeeper, notify: false);
        });
    }

    /** Record payment. Safe to call twice: the second call changes nothing. */
    public function markPaid(StoreOrder $order, string $method, ?User $recordedBy, array $gatewayData = [], bool $notify = true): StoreOrder
    {
        return DB::transaction(function () use ($order, $method, $recordedBy, $gatewayData, $notify) {
            $order = StoreOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->isPaid()) {
                return $order;
            }
            throw_if(in_array($order->status, ['refunded'], true), new StockException('This order was refunded.'));

            // Paid after the hold ran out: hold the stock again where it is still there.
            if ($order->status === 'cancelled') {
                foreach ($order->items as $item) {
                    try {
                        $this->ledger->reserve($item->variant, $item->quantity);
                    } catch (StockException) {
                        // Short: the storekeeper hands over what there is (partial collection) and follows up.
                    }
                }
            }

            $order->update([
                'status' => 'paid', 'payment_method' => $method, 'paid_at' => now(), 'reserved_until' => null,
                'payment_recorded_by' => $recordedBy?->id, 'cancelled_reason' => null,
                'gateway_data' => $gatewayData ? array_intersect_key($gatewayData, array_flip(['id', 'reference', 'amount', 'channel', 'paid_at'])) : $order->gateway_data,
            ]);
            activity()->performedOn($order)->causedBy($recordedBy)->event('store_paid')->withProperties(['method' => $method])->log('Store order paid');

            if ($notify) {
                $this->notify($order, 'store_receipt', ['amount' => Money::format($order->total_kobo)]);
            }

            return $order;
        });
    }

    /** Paystack confirmed a payment (callback or webhook). */
    public function confirmOnline(string $reference, int $amountKobo, array $data): ?StoreOrder
    {
        $order = StoreOrder::where('reference', $reference)->first();
        if (! $order || $order->isPaid()) {
            return $order;
        }
        if ($amountKobo < $order->total_kobo) {
            activity()->performedOn($order)->event('store_underpaid')->withProperties(['paid' => $amountKobo])->log('Online payment less than the order total');

            return $order;
        }

        return $this->markPaid($order, 'paystack', null, $data);
    }

    /** The bursar puts the order on the child's term invoice; it then counts as paid for pickup. */
    public function chargeToInvoice(StoreOrder $order, User $user): StoreOrder
    {
        return DB::transaction(function () use ($order, $user) {
            throw_if($order->isPaid(), new StockException('This order is already paid.'));
            throw_unless($order->student_id, new StockException('Only an order for a student can go on a fees invoice.'));
            $invoice = Invoice::where('student_id', $order->student_id)->where('term_id', Term::current()?->id)
                ->whereIn('status', ['open', 'paid'])->latest('id')->first();
            throw_unless($invoice, new StockException('This child has no invoice for the current term. Raise the term invoices first.'));

            $line = InvoiceLine::create([
                'invoice_id' => $invoice->id, 'description' => 'School store order '.$order->number,
                'amount_kobo' => $order->total_kobo, 'discount_kobo' => 0, 'paid_kobo' => 0, 'sort' => 900,
            ]);
            $invoice->settle();
            $order->update(['invoice_line_id' => $line->id]);

            return $this->markPaid($order, 'invoice', $user);
        });
    }

    /**
     * Hand items over. $quantities is order item id => quantity; anything
     * not listed stays on the order for later (partial collection).
     *
     * @param  array<int, int>  $quantities
     */
    public function collect(StoreOrder $order, array $quantities, User $user, ?string $clientId = null, bool $notify = true): StoreOrder
    {
        return DB::transaction(function () use ($order, $quantities, $user, $clientId, $notify) {
            $order = StoreOrder::with('items.variant.item')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status === 'collected') {
                throw new StockException('This pickup code has already been used: everything on order '.$order->number.' was collected '.$order->collected_at?->timezone(config('figureedu.timezone'))->format('j M, g:ia').'.');
            }
            if (! $order->canCollect()) {
                throw new StockException(match ($order->status) {
                    'pending', 'reserved' => 'Order '.$order->number.' is not paid yet. Record the payment first.',
                    default => 'Order '.$order->number.' is '.strtolower($order->statusLabel()).'.',
                });
            }

            $handed = [];
            foreach ($order->items as $item) {
                $qty = (int) ($quantities[$item->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                throw_if($qty > $item->remaining(), new StockException("Only {$item->remaining()} of {$item->description} left to collect."));
                $this->ledger->collect($item->variant, $qty, $user, [
                    'store_order_id' => $order->id, 'unit_price_kobo' => $item->unit_price_kobo, 'unit_cost_kobo' => $item->unit_cost_kobo,
                    'reason' => 'Order '.$order->number,
                ]);
                $item->increment('collected_quantity', $qty);
                $handed[] = ['item' => $item->id, 'quantity' => $qty];
            }
            throw_if($handed === [], new StockException('Choose at least one item to hand over.'));

            Pickup::create(['store_order_id' => $order->id, 'user_id' => $user->id, 'items' => $handed, 'client_id' => $clientId, 'collected_at' => now()]);
            $done = $order->items->every(fn (StoreOrderItem $i) => $i->remaining() === 0);
            $order->update(['status' => $done ? 'collected' : 'partly_collected', 'collected_at' => $done ? now() : null]);

            if ($notify && $order->channel === 'portal') {
                $this->notify($order, 'store_collected', ['status' => $done ? 'collected in full' : 'partly collected; the rest will be ready soon']);
            }

            return $order->refresh();
        });
    }

    /** Cancel an unpaid order and free its stock. */
    public function cancel(StoreOrder $order, string $reason): StoreOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = StoreOrder::with('items.variant')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            throw_unless(in_array($order->status, ['pending', 'reserved'], true), new StockException('Only an unpaid order can be cancelled. Ask for a refund instead.'));
            $this->releaseRemaining($order);
            $order->update(['status' => 'cancelled', 'cancelled_reason' => $reason, 'reserved_until' => null]);

            return $order;
        });
    }

    /** Release unpaid orders whose hold has run out. */
    public function expireHolds(): int
    {
        $n = 0;
        foreach (StoreOrder::whereIn('status', ['pending', 'reserved'])->where('reserved_until', '<', now())->get() as $order) {
            $this->cancel($order, $order->status === 'pending' ? 'Online payment not completed in time' : 'Not paid within '.self::PICKUP_HOLD_DAYS.' days');
            $n++;
        }

        return $n;
    }

    /** Approved refund: what was not collected goes back on sale; returned items come back into stock. */
    public function refund(StoreOrder $order, User $approver, bool $itemsReturned, ?int $requestId = null): StoreOrder
    {
        return DB::transaction(function () use ($order, $approver, $itemsReturned, $requestId) {
            $order = StoreOrder::with('items.variant')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            throw_unless($order->isPaid() && $order->status !== 'refunded', new StockException('Only a paid order can be refunded.'));
            throw_if($order->payment_method === 'invoice', new StockException('This order is on the fees invoice: adjust the invoice instead.'));

            $this->releaseRemaining($order);
            if ($itemsReturned) {
                foreach ($order->items->where('collected_quantity', '>', 0) as $item) {
                    $this->ledger->move($item->variant, $item->collected_quantity, 'return', $approver, [
                        'store_order_id' => $order->id, 'inventory_request_id' => $requestId, 'unit_cost_kobo' => $item->unit_cost_kobo,
                        'reason' => 'Refund of order '.$order->number,
                    ]);
                }
            }
            $order->update(['status' => 'refunded']);

            return $order;
        });
    }

    private function releaseRemaining(StoreOrder $order): void
    {
        foreach ($order->items as $item) {
            if ($item->remaining() > 0) {
                $this->ledger->release($item->variant, $item->remaining());
            }
        }
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (StoreOrder::where('pickup_code', $code)->exists());

        return $code;
    }

    /** Normalise what someone typed or scanned: upper case, no spaces or dashes. */
    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    private function notify(StoreOrder $order, string $template, array $vars): void
    {
        $body = Templates::render($template, $vars + [
            'order' => $order->number, 'code' => $order->pickup_code, 'student' => $order->student?->first_name ?? '', 'school' => $this->current->get()->name,
        ]);
        if ($order->guardian) {
            $this->messenger->send($order->guardian->phone, $body, $template, ['guardian_id' => $order->guardian_id, 'student_id' => $order->student_id]);
        } elseif ($order->student) {
            $this->messenger->toGuardians($order->student, $body, $template);
        }
    }
}
