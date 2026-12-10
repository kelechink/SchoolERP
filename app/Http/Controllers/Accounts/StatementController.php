<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Term;
use App\Services\Accounts\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Income and expenditure, and the cash book, for a period (the current term by default). */
class StatementController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    private function period(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $term = Term::current();
        $from = $request->query('from') ? Carbon::parse($request->query('from')) : ($term?->starts_on ? Carbon::parse($term->starts_on) : now()->startOfMonth());
        $to = $request->query('to') ? Carbon::parse($request->query('to')) : now();

        return [$from->startOfDay(), $to->endOfDay()];
    }

    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);

        return view('accounts.statement', ['from' => $from, 'to' => $to, 'statement' => $this->ledger->statement($from, $to),
            'pending' => Expense::where('status', 'pending')->count()]);
    }

    public function cashBook(Request $request): View
    {
        [$from, $to] = $this->period($request);

        return view('accounts.cashbook', ['from' => $from, 'to' => $to, 'rows' => $this->ledger->cashBook($from, $to), 'methods' => Payment::METHODS + Expense::METHODS]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $rows = $this->ledger->cashBook($from, $to);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Account', 'Details', 'Method', 'Money in (NGN)', 'Money out (NGN)', 'Balance (NGN)']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['date']->format('Y-m-d'), $r['line'], $r['detail'], $r['method'], $r['in'] / 100, $r['out'] / 100, $r['balance'] / 100]);
            }
            fclose($out);
        }, 'cash-book-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
