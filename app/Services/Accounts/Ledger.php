<?php

namespace App\Services\Accounts;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\StoreOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A simple income and expenditure account built from what the school already
 * records: fee payments in, store sales in, payroll and approved expenses out.
 * Store orders charged to the fees invoice are left out of store sales: their
 * money arrives as a fee payment and is counted there.
 */
class Ledger
{
    /** @return array{income: array<string, int>, expenditure: array<string, int>, total_in: int, total_out: int, surplus: int, months: Collection} */
    public function statement(Carbon $from, Carbon $to): array
    {
        $in = $this->incomeRows($from, $to);
        $out = $this->expenditureRows($from, $to);

        $income = $in->groupBy('line')->map->sum('amount')->sortDesc()->all();
        $expenditure = $out->groupBy('line')->map->sum('amount')->sortDesc()->all();
        $months = $in->map(fn ($r) => $r + ['dir' => 'in'])->concat($out->map(fn ($r) => $r + ['dir' => 'out']))
            ->groupBy(fn ($r) => $r['date']->format('Y-m'))->sortKeys()
            ->map(fn ($rows, $month) => ['month' => Carbon::createFromFormat('Y-m', $month)->format('M Y'),
                'in' => $rows->where('dir', 'in')->sum('amount'), 'out' => $rows->where('dir', 'out')->sum('amount')])->values();

        $totalIn = array_sum($income);
        $totalOut = array_sum($expenditure);

        return compact('income', 'expenditure', 'months') + ['total_in' => $totalIn, 'total_out' => $totalOut, 'surplus' => $totalIn - $totalOut];
    }

    /** Every movement, oldest first, with a running balance: the cash book. */
    public function cashBook(Carbon $from, Carbon $to): Collection
    {
        $balance = 0;

        return $this->incomeRows($from, $to)->map(fn ($r) => $r + ['in' => $r['amount'], 'out' => 0])
            ->concat($this->expenditureRows($from, $to)->map(fn ($r) => $r + ['in' => 0, 'out' => $r['amount']]))
            ->sortBy(fn ($r) => $r['date']->timestamp)->values()
            ->map(function ($r) use (&$balance) {
                $balance += $r['in'] - $r['out'];

                return $r + ['balance' => $balance];
            });
    }

    private function incomeRows(Carbon $from, Carbon $to): Collection
    {
        $fees = Payment::where('status', 'successful')->whereBetween('paid_at', [$from, $to])->get(['paid_at', 'amount_kobo', 'method', 'receipt_no'])
            ->map(fn ($p) => ['date' => $p->paid_at, 'line' => 'School fees', 'detail' => 'Fee payment '.$p->receipt_no, 'method' => $p->method, 'amount' => $p->amount_kobo]);
        $store = StoreOrder::whereNotNull('paid_at')->whereBetween('paid_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'refunded'])->where('payment_method', '!=', 'invoice')->get(['paid_at', 'total_kobo', 'number', 'payment_method'])
            ->map(fn ($o) => ['date' => $o->paid_at, 'line' => 'Store sales', 'detail' => 'Store order '.$o->number, 'method' => $o->payment_method, 'amount' => $o->total_kobo]);

        return $fees->concat($store);
    }

    private function expenditureRows(Carbon $from, Carbon $to): Collection
    {
        $expenses = Expense::with('category')->where('status', 'approved')->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])->get()
            ->map(fn ($e) => ['date' => $e->spent_on, 'line' => $e->category->name, 'detail' => $e->payee.($e->description ? ': '.$e->description : ''), 'method' => $e->method, 'amount' => $e->amount_kobo]);
        $payroll = PayrollRun::where('status', 'paid')->whereBetween('paid_at', [$from, $to])->get(['paid_at', 'gross_kobo', 'month'])
            ->map(fn ($r) => ['date' => $r->paid_at, 'line' => 'Salaries (payroll)', 'detail' => 'Payroll '.$r->month?->format('M Y'), 'method' => 'transfer', 'amount' => $r->gross_kobo]);

        return $expenses->concat($payroll);
    }
}
