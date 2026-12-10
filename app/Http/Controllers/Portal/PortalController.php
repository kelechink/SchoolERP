<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Fees\PayController;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\CbtAttempt;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Payment;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Services\Attendance\AttendanceRecorder;
use App\Services\Fees\Balance;
use App\Services\Fees\FeeClearance;
use App\Services\Results\ReportCardData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The parent portal, built for phones: each child's fees (with a pay link),
 * published results (subject to the fee-clearance rule), attendance and
 * assignments. A parent only ever sees their own children.
 */
class PortalController extends Controller
{
    /** @return Collection<int, Student> */
    private function children(Request $request): Collection
    {
        $guardianIds = Guardian::where('user_id', $request->user()->id)->pluck('id');

        return Student::whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardianIds))
            ->where('status', 'active')->orderBy('first_name')->get();
    }

    private function ownChild(Request $request, Student $student): Student
    {
        abort_unless($this->children($request)->contains('id', $student->id), 404);

        return $student;
    }

    public function home(Request $request): View
    {
        $children = $this->children($request);
        $term = Term::current();
        $balances = Balance::forStudents($children->pluck('id'));

        return view('portal.home', [
            'children' => $children->map(fn ($c) => [
                'student' => $c,
                'arm' => $c->currentEnrollment?->classArm,
                'balance' => $balances[$c->id] ?? 0,
                'attendance' => $term ? AttendanceRecorder::summary($term, [$c->id])[$c->id] : null,
            ]),
            'messages' => Message::where('to', $request->user()->phone)->where('kind', '!=', 'otp')->where('status', 'sent')->latest('id')->limit(5)->get(),
        ]);
    }

    public function child(Request $request, Student $student, FeeClearance $clearance): View
    {
        $this->ownChild($request, $student);
        $term = Term::current();
        $enrollment = $student->currentEnrollment;
        $openInvoice = Invoice::with('lines')->where('student_id', $student->id)->open()->latest('id')->first();

        $published = ResultSummary::with('term.academicSession')->where('student_id', $student->id)->get()
            ->filter(fn ($s) => ResultPublication::isLocked($s->term_id, $s->class_arm_id))
            ->sortByDesc(fn ($s) => $s->term->starts_on)->values();

        return view('portal.child', [
            'student' => $student,
            'arm' => $enrollment?->classArm,
            'balance' => Balance::forStudent($student),
            'openInvoice' => $openInvoice,
            'payLink' => $openInvoice ? PayController::link($openInvoice) : null,
            'payments' => Payment::where(['student_id' => $student->id, 'status' => 'successful'])->latest('paid_at')->limit(10)->get(),
            'results' => $published,
            'access' => $clearance->resultAccess($student),
            'attendance' => $term ? AttendanceRecord::where(['student_id' => $student->id, 'term_id' => $term->id])->latest('date')->limit(20)->get() : collect(),
            'summary' => $term ? AttendanceRecorder::summary($term, [$student->id])[$student->id] : null,
            'assignments' => $enrollment ? Assignment::with('subject')->where('class_arm_id', $enrollment->class_arm_id)
                ->where(fn ($q) => $q->whereNull('due_on')->orWhereDate('due_on', '>=', today()->subDays(7)))->latest('id')->limit(20)->get() : collect(),
            'practice' => $request->user()->school->hasModule('cbt') ? CbtAttempt::with('test.subject')->where('student_id', $student->id)
                ->whereHas('test', fn ($q) => $q->where('kind', 'practice')->where('status', '!=', 'draft'))->latest('id')->limit(8)->get() : null,
            'practicePin' => $request->user()->school->hasModule('cbt') ? $student->practicePin() : null,
        ]);
    }

    public function result(Request $request, Student $student, Term $term, FeeClearance $clearance): View
    {
        $this->ownChild($request, $student);
        $summary = ResultSummary::where(['student_id' => $student->id, 'term_id' => $term->id])->firstOrFail();
        abort_unless(ResultPublication::isLocked($term->id, $summary->class_arm_id), 404);
        $access = $clearance->resultAccess($student);
        abort_if($access === 'none', 403, 'Results are available once fees are cleared. Please contact the bursary.');

        return view('portal.result', [
            'student' => $student, 'term' => $term->load('academicSession'), 'summary' => $summary, 'access' => $access,
            'subjects' => $access === 'full' ? SubjectResult::with('subject')->where(['student_id' => $student->id, 'term_id' => $term->id])->get()->sortBy('subject.name') : collect(),
            'positionsEnabled' => (bool) $request->user()->school->setting('positions_enabled'),
        ]);
    }

    public function reportCard(Request $request, Student $student, Term $term, FeeClearance $clearance, ReportCardData $data): Response
    {
        $this->ownChild($request, $student);
        $summary = ResultSummary::where(['student_id' => $student->id, 'term_id' => $term->id])->firstOrFail();
        abort_unless(ResultPublication::isLocked($term->id, $summary->class_arm_id), 404);
        abort_unless($clearance->resultAccess($student) === 'full', 403, 'The report card is available once fees are cleared.');

        return Pdf::loadView('pdf.report-cards', ['cards' => [$data->build($student, $term)]])->setPaper('a4')
            ->stream('report-'.str($student->admission_no)->slug().'.pdf');
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        $this->ownChild($request, $payment->student);
        abort_unless($payment->isSuccessful(), 404);
        $payment->load(['student', 'allocations.line.invoice', 'recorder']);

        return Pdf::loadView('pdf.receipt', ['payment' => $payment, 'school' => $request->user()->school, 'balance' => Balance::forStudent($payment->student_id)])
            ->setPaper('a5')->stream(str($payment->receipt_no)->slug().'.pdf');
    }

    public function attachment(Request $request, Assignment $assignment): Response
    {
        $children = $this->children($request);
        $arms = $children->map(fn ($c) => $c->currentEnrollment?->class_arm_id)->filter();
        abort_unless($arms->contains($assignment->class_arm_id) && $assignment->attachment_path, 404);

        return Storage::disk('local')->download($assignment->attachment_path, $assignment->attachment_name);
    }
}
