<?php

namespace App\Services\Fees;

use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Raises one invoice per active student for a term from the fee structure of
 * their class: compulsory items, the optional items they take, their
 * discounts, and any unpaid balance from earlier invoices brought forward
 * (the earlier invoice is then marked "carried"). Existing invoices are left
 * alone, so running it again only picks up new students.
 */
class InvoiceGenerator
{
    public function __construct(private PaymentAllocator $allocator) {}

    /** @return int invoices created */
    public function generate(Term $term, ?int $classId = null, ?User $by = null, ?string $dueOn = null): int
    {
        $structures = FeeStructure::with('feeItem')->where('term_id', $term->id)->get()->groupBy('school_class_id');

        $enrollments = Enrollment::with(['classArm', 'student.discounts', 'student.optionalFees'])
            ->where('academic_session_id', $term->academic_session_id)
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->when($classId, fn ($q) => $q->whereHas('classArm', fn ($a) => $a->where('school_class_id', $classId)))
            ->get();

        $existing = Invoice::where('term_id', $term->id)->pluck('student_id')->flip();
        $created = 0;

        foreach ($enrollments as $enrollment) {
            if (isset($existing[$enrollment->student_id])) {
                continue;
            }
            $items = $structures->get($enrollment->classArm->school_class_id, collect());
            $this->invoiceFor($enrollment->student, $term, $items, $by, $dueOn);
            $created++;
        }

        return $created;
    }

    public function invoiceFor(Student $student, Term $term, $structures, ?User $by = null, ?string $dueOn = null): Invoice
    {
        return DB::transaction(function () use ($student, $term, $structures, $by, $dueOn) {
            $invoice = Invoice::create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'number' => Sequence::next(Invoice::class, 'number', 'INV'),
                'status' => 'open',
                'due_on' => $dueOn ?? $term->starts_on?->copy()->addWeeks(2),
                'created_by' => $by?->id,
            ]);

            // Unpaid balances from earlier terms come first.
            $earlier = Invoice::with(['lines', 'term'])->where('student_id', $student->id)->open()
                ->where('id', '!=', $invoice->id)->get();
            foreach ($earlier as $old) {
                $due = $old->balanceKobo();
                if ($due > 0) {
                    InvoiceLine::create([
                        'invoice_id' => $invoice->id, 'description' => 'Balance brought forward ('.$old->number.')',
                        'amount_kobo' => $due, 'sort' => 0, 'is_carry_forward' => true,
                    ]);
                }
                $old->update(['status' => $due > 0 ? 'carried' : 'paid', 'carried_to_invoice_id' => $due > 0 ? $invoice->id : null]);
            }

            // Money owed from before FigureEdu (imported), added once.
            if ($student->opening_balance_kobo > 0) {
                self::addOpeningBalance($invoice, $student);
            }

            $optional = $student->optionalFees->pluck('id')->flip();
            $discounts = $student->discounts->where('is_active', true);

            foreach ($structures->sortBy(fn ($s) => [$s->feeItem->priority, $s->feeItem->name]) as $structure) {
                $item = $structure->feeItem;
                if (! $item->is_active || ($item->is_optional && ! isset($optional[$item->id])) || $structure->amount_kobo <= 0) {
                    continue;
                }

                $discount = 0;
                foreach ($discounts as $d) {
                    if ($d->fee_item_id === $item->id || ($d->fee_item_id === null && ! $item->is_optional)) {
                        $discount += $d->amountOn($structure->amount_kobo - $discount);
                    }
                }

                InvoiceLine::create([
                    'invoice_id' => $invoice->id, 'fee_item_id' => $item->id, 'description' => $item->name,
                    'amount_kobo' => $structure->amount_kobo, 'discount_kobo' => min($discount, $structure->amount_kobo),
                    'sort' => $item->priority,
                ]);
            }

            $this->allocator->applyCredit($student->id);
            $invoice->refresh()->settle();

            return $invoice;
        });
    }

    /** Put a student's imported opening balance on an invoice and clear it from the student. */
    public static function addOpeningBalance(Invoice $invoice, Student $student): void
    {
        InvoiceLine::create([
            'invoice_id' => $invoice->id, 'description' => 'Opening balance'.($student->opening_balance_note ? ' ('.$student->opening_balance_note.')' : ' (before FigureEdu)'),
            'amount_kobo' => $student->opening_balance_kobo, 'sort' => 0, 'is_carry_forward' => true,
        ]);
        $student->forceFill(['opening_balance_kobo' => 0])->save();
    }
}
