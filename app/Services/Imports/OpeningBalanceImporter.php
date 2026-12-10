<?php

namespace App\Services\Imports;

use App\Models\Invoice;
use App\Models\Student;
use App\Models\Term;
use App\Services\Fees\InvoiceGenerator;

/**
 * What each student still owed in the old system. If the student already has
 * an invoice this term, the balance is added to it at once; otherwise it waits
 * on the student and goes on their next invoice.
 */
class OpeningBalanceImporter extends Importer
{
    private array $students = [];

    public function label(): string
    {
        return 'Opening fee balances';
    }

    public function headings(): array
    {
        return ['admission_no', 'amount_owed', 'note'];
    }

    public function examples(): array
    {
        return [['DAA/2026/0001', '45000', 'Second term 2025/2026 arrears']];
    }

    protected function rules(): array
    {
        return [
            'admission_no' => ['required', 'max:40'],
            'amount_owed' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'note' => ['nullable', 'max:100'],
        ];
    }

    protected function check(array $row, int $line): array
    {
        $student = Student::where('admission_no', $row['admission_no'])->first();
        if (! $student) {
            return ["No student has admission number {$row['admission_no']}. Import students first."];
        }
        if (isset($this->students[$student->id])) {
            return ["{$row['admission_no']} appears more than once. Put one total per student."];
        }
        if ($student->opening_balance_kobo > 0) {
            return ["{$row['admission_no']} already has an opening balance waiting. It was imported before."];
        }
        $this->students[$student->id] = true;

        return [];
    }

    protected function save(array $row): void
    {
        $student = Student::where('admission_no', $row['admission_no'])->firstOrFail();
        $student->forceFill(['opening_balance_kobo' => (int) round($row['amount_owed'] * 100), 'opening_balance_note' => $row['note']])->save();

        $invoice = ($term = Term::current()) ? Invoice::where(['student_id' => $student->id, 'term_id' => $term->id])->first() : null;
        if ($invoice) {
            InvoiceGenerator::addOpeningBalance($invoice, $student);
            $invoice->refresh()->settle();
        }
    }
}
