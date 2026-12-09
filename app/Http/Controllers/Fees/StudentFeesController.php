<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\FeeItem;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Fees\Balance;
use App\Services\Fees\DedicatedAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A student's fee statement: invoices, payments, discounts, optional items, dedicated account. */
class StudentFeesController extends Controller
{
    public function show(Student $student): View
    {
        $student->load(['invoices' => fn ($q) => $q->with(['lines', 'term.academicSession'])->latest('id'), 'discounts', 'optionalFees', 'dedicatedAccount']);

        return view('fees.student', [
            'student' => $student,
            'payments' => Payment::where('student_id', $student->id)->whereIn('status', ['successful', 'pending_approval', 'rejected'])->latest('paid_at')->get(),
            'balance' => Balance::forStudent($student),
            'discounts' => Discount::where('is_active', true)->orderBy('name')->get(),
            'optionalItems' => FeeItem::where(['is_optional' => true, 'is_active' => true])->orderBy('name')->get(),
            'methods' => array_intersect_key(Payment::METHODS, array_flip(Payment::MANUAL_METHODS)),
        ]);
    }

    public function extras(Request $request, Student $student): RedirectResponse
    {
        abort_unless($request->user()->can('fees.manage'), 403);
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'discounts' => ['array'], 'discounts.*' => [Rule::exists('discounts', 'id')->where('school_id', $sid)],
            'optional' => ['array'], 'optional.*' => [Rule::exists('fee_items', 'id')->where('school_id', $sid)->where('is_optional', true)],
        ]);
        $student->discounts()->sync($data['discounts'] ?? []);
        $student->optionalFees()->sync($data['optional'] ?? []);
        activity()->performedOn($student)->event('fees_extras')->withProperties($data)->log('Discounts and optional items changed');

        return back()->with('status', 'Saved. These apply to the next invoice raised.');
    }

    public function dedicatedAccount(Request $request, Student $student, DedicatedAccounts $accounts): RedirectResponse
    {
        abort_unless($request->user()->can('fees.manage'), 403);

        try {
            $account = $accounts->provision($student);
        } catch (\RuntimeException $e) {
            report($e);

            return back()->with('error', 'Could not create the account: '.$e->getMessage());
        }

        return back()->with('status', $account->account_number ? "Account ready: {$account->bank_name} {$account->account_number}." : 'Account requested; the bank will confirm shortly.');
    }
}
