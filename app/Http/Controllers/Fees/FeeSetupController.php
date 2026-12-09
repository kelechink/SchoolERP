<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Fee items, the per-class fee structure for a term, and discounts. */
class FeeSetupController extends Controller
{
    public function items(): View
    {
        return view('fees.items', [
            'items' => FeeItem::orderBy('priority')->orderBy('name')->get(),
            'discounts' => Discount::with('feeItem')->withCount('students')->orderBy('name')->get(),
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('fee_items')->where('school_id', $request->user()->school_id)],
            'category' => ['required', Rule::in(array_keys(FeeItem::CATEGORIES))],
            'is_optional' => ['boolean'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        FeeItem::create($data + ['priority' => $data['priority'] ?? 100]);

        return back()->with('status', 'Fee item added.');
    }

    public function updateItem(Request $request, FeeItem $item): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('fee_items')->where('school_id', $request->user()->school_id)->ignore($item->id)],
            'category' => ['required', Rule::in(array_keys(FeeItem::CATEGORIES))],
            'is_optional' => ['boolean'],
            'is_active' => ['boolean'],
            'priority' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        $item->update($data + ['is_optional' => false, 'is_active' => false]);

        return back()->with('status', 'Fee item saved.');
    }

    public function storeDiscount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0'],
            'fee_item_id' => ['nullable', Rule::exists('fee_items', 'id')->where('school_id', $request->user()->school_id)],
        ]);
        if ($data['type'] === 'percent' && $data['value'] > 100) {
            return back()->withErrors(['value' => 'A percentage cannot be over 100.']);
        }
        $data['value'] = $data['type'] === 'fixed' ? Money::toKobo($data['value']) : (int) $data['value'];
        Discount::create($data);

        return back()->with('status', 'Discount added. Give it to students from their fees page.');
    }

    public function structure(Request $request): View
    {
        $term = $request->filled('term') ? Term::where('ulid', $request->string('term'))->firstOrFail() : Term::current();
        abort_if($term === null, 404, 'No current term. Set one in Setup.');

        return view('fees.structure', [
            'term' => $term,
            'terms' => Term::with('academicSession')->orderByDesc('starts_on')->get(),
            'classes' => SchoolClass::orderBy('level')->get(),
            'items' => FeeItem::where('is_active', true)->orderBy('priority')->orderBy('name')->get(),
            'amounts' => FeeStructure::where('term_id', $term->id)->get()->mapWithKeys(fn ($s) => [$s->school_class_id.'|'.$s->fee_item_id => $s->amount_kobo]),
        ]);
    }

    public function updateStructure(Request $request): RedirectResponse
    {
        $term = Term::where('ulid', $request->string('term'))->firstOrFail();
        $data = $request->validate(['amounts' => ['array'], 'amounts.*' => ['array'], 'amounts.*.*' => ['nullable', 'regex:/^[0-9,]+(\.[0-9]{1,2})?$/']]);
        $classIds = SchoolClass::pluck('id')->flip();
        $itemIds = FeeItem::pluck('id')->flip();

        foreach ($data['amounts'] ?? [] as $classId => $row) {
            foreach ($row as $itemId => $amount) {
                if (! isset($classIds[$classId], $itemIds[$itemId])) {
                    continue;
                }
                $kobo = $amount === null || $amount === '' ? 0 : Money::toKobo($amount);
                $keys = ['term_id' => $term->id, 'school_class_id' => $classId, 'fee_item_id' => $itemId];
                $kobo > 0 ? FeeStructure::updateOrCreate($keys, ['amount_kobo' => $kobo]) : FeeStructure::where($keys)->delete();
            }
        }

        activity()->event('updated')->withProperties(['term' => $term->name])->log('Fee structure updated');

        return back()->with('status', 'Fee structure saved. New invoices use these amounts; existing invoices are unchanged.');
    }

    /** Copy one term's structure into another. */
    public function copyStructure(Request $request): RedirectResponse
    {
        $from = Term::where('ulid', $request->string('from'))->firstOrFail();
        $to = Term::where('ulid', $request->string('term'))->firstOrFail();
        abort_if($from->id === $to->id, 422);

        foreach (FeeStructure::where('term_id', $from->id)->get() as $s) {
            FeeStructure::updateOrCreate(['term_id' => $to->id, 'school_class_id' => $s->school_class_id, 'fee_item_id' => $s->fee_item_id], ['amount_kobo' => $s->amount_kobo]);
        }

        return back()->with('status', 'Copied from '.$from->name.'.');
    }
}
