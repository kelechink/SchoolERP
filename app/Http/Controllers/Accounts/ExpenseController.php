<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Term;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Recording money spent, and approving it. Nobody approves their own expense. */
class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canAny(['expenses.record', 'expenses.approve', 'accounts.view']), 403);
        ExpenseCategory::ensureDefaults();
        $expenses = Expense::with(['category', 'recorder', 'approver'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('category'), fn ($q, $c) => $q->where('expense_category_id', $c))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('spent_on', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('spent_on', '<=', $d))
            ->latest('spent_on')->latest('id')->paginate(30)->withQueryString();

        return view('accounts.expenses', [
            'expenses' => $expenses,
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'pending' => Expense::where('status', 'pending')->count(),
            'pendingKobo' => (int) Expense::where('status', 'pending')->sum('amount_kobo'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('school_id', app(CurrentSchool::class)->id())->where('is_active', true)],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'payee' => ['required', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(Expense::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $expense = Expense::create([
            'expense_category_id' => $data['expense_category_id'], 'spent_on' => $data['spent_on'], 'amount_kobo' => (int) round($data['amount'] * 100),
            'payee' => $data['payee'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'description' => $data['description'] ?? null,
            'term_id' => Term::current()?->id, 'recorded_by' => $request->user()->id,
        ]);
        if ($file = $request->file('receipt')) {
            $expense->update(['receipt_path' => $file->store('schools/'.$expense->school_id.'/expenses', 'local')]);
        }

        return back()->with('status', 'Expense recorded. Someone else with approval rights must approve it before it counts.');
    }

    public function approve(Request $request, Expense $expense): RedirectResponse
    {
        $this->guardReview($request, $expense);
        $expense->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('status', 'Expense approved.');
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        $this->guardReview($request, $expense);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $expense->update(['status' => 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'review_note' => $data['reason']]);

        return back()->with('status', 'Expense rejected.');
    }

    public function receipt(Request $request, Expense $expense): Response
    {
        abort_unless($request->user()->canAny(['expenses.record', 'expenses.approve', 'accounts.view']), 403);
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->response($expense->receipt_path);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('expense_categories')->where('school_id', app(CurrentSchool::class)->id())]]);
        ExpenseCategory::create($data);

        return back()->with('status', 'Category added.');
    }

    private function guardReview(Request $request, Expense $expense): void
    {
        abort_if($expense->status !== 'pending', 422, 'This expense has already been reviewed.');
        abort_if($expense->recorded_by === $request->user()->id, 403, 'Someone else must approve an expense you recorded.');
    }
}
