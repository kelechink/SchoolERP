<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryRequest;
use App\Models\StoreCashReconciliation;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\Inventory\InventoryApprovals;
use App\Services\Inventory\StockException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Requests waiting for the bursar, and the daily check of cash taken at the store. */
class ApprovalController extends Controller
{
    public function index(): View
    {
        return view('inventory.approvals', [
            'pending' => InventoryRequest::with('variant.item', 'order.student', 'department', 'staff', 'requester')->where('status', 'pending')->oldest()->get(),
            'recent' => InventoryRequest::with('variant.item', 'order', 'requester', 'decider')->where('status', '!=', 'pending')->latest('decided_at')->limit(15)->get(),
            'cashDays' => self::cashDays(),
            'reconciled' => StoreCashReconciliation::with('storekeeper', 'reconciler')->latest('for_date')->limit(15)->get(),
        ]);
    }

    public function decide(Request $request, InventoryRequest $inventoryRequest, InventoryApprovals $approvals): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,decline'], 'note' => ['nullable', 'string', 'max:255']]);
        try {
            $approvals->decide($inventoryRequest, $data['decision'] === 'approve', $request->user(), $data['note'] ?? null);
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Declined.');
    }

    /**
     * Store payments per storekeeper per day over the last 14 days that are
     * not reconciled yet (today included).
     *
     * @return Collection<int, array{date: string, user: ?User, cash: int, pos: int, transfer: int}>
     */
    public static function cashDays(): Collection
    {
        $tz = config('figureedu.timezone');
        $done = StoreCashReconciliation::where('for_date', '>=', today()->subDays(14))->get()
            ->map(fn ($r) => $r->for_date->toDateString().'|'.$r->storekeeper_id)->flip();

        return StoreOrder::with('recorder')->whereIn('payment_method', ['cash', 'pos', 'transfer'])->whereNotNull('paid_at')
            ->whereNotNull('payment_recorded_by')->where('paid_at', '>=', now()->subDays(14))->get()
            ->groupBy(fn ($o) => $o->paid_at->timezone($tz)->toDateString().'|'.$o->payment_recorded_by)
            ->reject(fn ($os, $key) => isset($done[$key]))
            ->map(fn ($os, $key) => [
                'date' => explode('|', $key)[0], 'user' => $os->first()->recorder,
                'cash' => (int) $os->where('payment_method', 'cash')->sum('total_kobo'), 'pos' => (int) $os->where('payment_method', 'pos')->sum('total_kobo'),
                'transfer' => (int) $os->where('payment_method', 'transfer')->sum('total_kobo'),
            ])->sortBy('date')->values();
    }

    public function reconcile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'for_date' => ['required', 'date', 'before_or_equal:today'], 'storekeeper_id' => ['required', 'integer'],
            'counted' => ['required', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $day = self::cashDays()->first(fn ($d) => $d['date'] === CarbonImmutable::parse($data['for_date'])->toDateString() && $d['user']?->id === (int) $data['storekeeper_id']);
        abort_unless($day, 404);

        $counted = Money::toKobo($data['counted']);
        StoreCashReconciliation::create([
            'for_date' => $day['date'], 'storekeeper_id' => $day['user']->id, 'expected_kobo' => $day['cash'], 'counted_kobo' => $counted,
            'notes' => $data['notes'] ?? null, 'reconciled_by' => $request->user()->id,
        ]);
        $variance = $counted - $day['cash'];
        activity()->causedBy($request->user())->event('store_cash_reconciled')->withProperties(['date' => $day['date'], 'expected' => $day['cash'], 'counted' => $counted])
            ->log('Store cash reconciled');

        return back()->with($variance === 0 ? 'status' : 'error', $variance === 0 ? 'Cash matches. Reconciled.'
            : 'Reconciled with a difference of '.Money::format(abs($variance)).($variance < 0 ? ' short.' : ' over.'));
    }
}
