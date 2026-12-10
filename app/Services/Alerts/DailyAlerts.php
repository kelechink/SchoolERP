<?php

namespace App\Services\Alerts;

use App\Mail\StaffDigest;
use App\Models\ItemVariant;
use App\Models\Payment;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Morning nudges for the people who must act: approvers about bank transfers
 * still waiting, storekeepers about stock at or below its reorder level.
 * Run inside a school (CurrentSchool set).
 */
class DailyAlerts
{
    public function __construct(private CurrentSchool $current, private Messenger $messenger) {}

    /** @return array{payments: int, low_stock: int} */
    public function run(): array
    {
        return ['payments' => $this->payments(), 'low_stock' => $this->lowStock()];
    }

    /** Approvers hear every morning while transfers wait: parents are waiting for receipts. */
    public function payments(): int
    {
        $waiting = Payment::where('status', 'pending_approval')->with('student')->oldest()->get();
        if ($waiting->isEmpty()) {
            return 0;
        }
        $oldest = $waiting->first()->created_at;
        $days = (int) $oldest->diffInDays(now());
        $total = Money::format($waiting->sum('amount_kobo'));
        $heading = "{$waiting->count()} bank payment(s) waiting for approval";
        $lines = $waiting->take(8)->map(fn (Payment $p) => ($p->student?->fullName() ?? 'Unknown student').': '.Money::format($p->amount_kobo).' ('.$p->created_at->timezone('Africa/Lagos')->format('j M').')')->all();
        if ($waiting->count() > 8) {
            $lines[] = 'and '.($waiting->count() - 8).' more';
        }
        array_unshift($lines, "Total {$total}; the oldest has waited ".($days === 0 ? 'since today' : $days.' day(s)').'.');

        return $this->tell($this->people('payments.approve'), $heading, $lines, route('fees.payments', ['status' => 'pending_approval']), 'Review payments',
            "{$this->current->get()->name}: {$heading} (total {$total}). Parents are waiting for receipts: ".route('fees.payments', ['status' => 'pending_approval']));
    }

    /** Storekeepers hear when the low list changes, and again each Monday while it stays low. */
    public function lowStock(): int
    {
        if (! $this->current->get()->hasModule('inventory')) {
            return 0;
        }
        $low = ItemVariant::where('is_active', true)->where('reorder_level', '>', 0)->whereColumn('on_hand', '<=', 'reorder_level')
            ->with('item')->orderBy('on_hand')->get();
        $key = 'low-stock:'.$this->current->id();
        $fingerprint = md5($low->map(fn ($v) => $v->id.':'.$v->on_hand)->join(','));
        if ($low->isEmpty()) {
            Cache::forget($key);

            return 0;
        }
        if (Cache::get($key) === $fingerprint && ! now()->timezone('Africa/Lagos')->isMonday()) {
            return 0;
        }
        Cache::put($key, $fingerprint, now()->addDays(8));

        $out = $low->where('on_hand', 0)->count();
        $heading = "{$low->count()} store item(s) at or below reorder level".($out ? ", {$out} out of stock" : '');
        $lines = $low->take(12)->map(fn (ItemVariant $v) => $v->name().': '.$v->on_hand.' left (reorder at '.$v->reorder_level.')')->all();
        if ($low->count() > 12) {
            $lines[] = 'and '.($low->count() - 12).' more';
        }

        return $this->tell($this->people('inventory.manage'), $heading, $lines, route('inventory.index'), 'Open the store',
            "{$this->current->get()->name}: {$heading}. ".collect($lines)->take(3)->join('; ').'. '.route('inventory.index'));
    }

    /** @return Collection<int, User> */
    private function people(string $permission): Collection
    {
        return User::where('is_active', true)->get()->filter(fn (User $u) => $u->can($permission))->values();
    }

    private function tell(Collection $people, string $heading, array $lines, string $url, string $button, string $whatsapp): int
    {
        foreach ($people as $user) {
            if ($user->email) {
                Mail::to($user->email)->queue(new StaffDigest($heading, $lines, $url, $button));
            }
            if ($user->phone) {
                $this->messenger->send($user->phone, $whatsapp, 'staff_digest');
            }
        }

        return $people->count();
    }
}
