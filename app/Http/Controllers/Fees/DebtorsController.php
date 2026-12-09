<?php

namespace App\Http\Controllers\Fees;

use App\Exports\DebtorsExport;
use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Instalment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Services\Fees\Balance;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DebtorsController extends Controller
{
    /** @return Collection<int, array{student: Student, arm: string, balance: int, overdue: int}> */
    public static function rows(?int $classId = null, int $minKobo = 1): Collection
    {
        $term = Term::current();
        if (! $term) {
            return collect();
        }

        $enrollments = Enrollment::with(['student.guardians', 'classArm.schoolClass'])
            ->where('academic_session_id', $term->academic_session_id)
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->when($classId, fn ($q) => $q->whereHas('classArm', fn ($a) => $a->where('school_class_id', $classId)))
            ->get();

        $balances = Balance::forStudents($enrollments->pluck('student_id'));

        // Instalments already due that are not covered by what has been paid.
        $overdue = Instalment::query()->join('invoices', 'invoices.id', '=', 'instalments.invoice_id')
            ->where('invoices.status', 'open')->whereDate('instalments.due_on', '<', today())
            ->whereIn('invoices.student_id', $enrollments->pluck('student_id'))
            ->groupBy('invoices.student_id')->selectRaw('invoices.student_id as sid, sum(instalments.amount_kobo) as due')->pluck('due', 'sid');

        return $enrollments
            ->filter(fn ($e) => ($balances[$e->student_id] ?? 0) >= $minKobo)
            ->map(fn ($e) => [
                'student' => $e->student,
                'arm' => $e->classArm->label(),
                'balance' => $balances[$e->student_id],
                'overdue' => (int) ($overdue[$e->student_id] ?? 0),
            ])
            ->sortByDesc('balance')->values();
    }

    public function index(Request $request): View
    {
        $rows = self::rows($request->integer('class') ?: null);

        return view('fees.debtors', [
            'rows' => $rows,
            'total' => $rows->sum('balance'),
            'classes' => SchoolClass::orderBy('level')->get(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        activity()->event('exported')->log('Debtors list exported');

        return Excel::download(new DebtorsExport(self::rows($request->integer('class') ?: null)), 'debtors-'.now()->format('Y-m-d').'.xlsx');
    }
}
