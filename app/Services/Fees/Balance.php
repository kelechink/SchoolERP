<?php

namespace App\Services\Fees;

use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Support\Collection;

/** Outstanding fees: open invoice lines less unused credit. Positive = owing. */
class Balance
{
    public static function forStudent(Student|int $student): int
    {
        $id = $student instanceof Student ? $student->id : $student;

        return self::forStudents([$id])[$id] ?? 0;
    }

    /** @return array<int, int> student id => balance in kobo */
    public static function forStudents(array|Collection $ids): array
    {
        $ids = collect($ids)->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $owing = InvoiceLine::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.status', 'open')
            ->whereIn('invoices.student_id', $ids)
            ->groupBy('invoices.student_id')
            ->selectRaw('invoices.student_id as sid, sum(invoice_lines.amount_kobo - invoice_lines.discount_kobo - invoice_lines.paid_kobo) as due')
            ->pluck('due', 'sid');

        $credit = Payment::where('status', 'successful')->whereIn('student_id', $ids)->where('unallocated_kobo', '>', 0)
            ->groupBy('student_id')->selectRaw('student_id, sum(unallocated_kobo) as credit')->pluck('credit', 'student_id');

        return $ids->mapWithKeys(fn ($id) => [$id => (int) ($owing[$id] ?? 0) - (int) ($credit[$id] ?? 0)])->all();
    }
}
