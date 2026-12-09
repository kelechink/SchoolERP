<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportCards;
use App\Models\ClassArm;
use App\Models\ReportBatch;
use App\Models\ResultSummary;
use App\Models\Student;
use App\Services\Results\ReportCardData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportCardController extends Controller
{
    public function student(Request $request, Student $student, ReportCardData $data): Response
    {
        $term = BroadsheetController::term($request);
        abort_unless(ResultSummary::where(['student_id' => $student->id, 'term_id' => $term->id])->exists(), 404, 'No computed result for this term.');

        return Pdf::loadView('pdf.report-cards', ['cards' => [$data->build($student, $term)]])
            ->setPaper('a4')
            ->stream('report-'.str($student->admission_no)->slug().'.pdf');
    }

    public function bulk(Request $request, ClassArm $arm): RedirectResponse
    {
        $term = BroadsheetController::term($request);

        $batch = ReportBatch::create([
            'term_id' => $term->id, 'class_arm_id' => $arm->id, 'requested_by' => $request->user()->id, 'status' => 'queued',
        ]);
        GenerateReportCards::dispatch($batch->school_id, $batch->id);

        return redirect()->route('results.batches')->with('status', 'Report cards for '.$arm->label().' are being prepared. This page shows when they are ready.');
    }

    public function batches(): View
    {
        return view('results.batches', [
            'batches' => ReportBatch::with(['term', 'classArm.schoolClass'])->latest('id')->limit(30)->get(),
        ]);
    }

    /** A short-lived signed link to the finished PDF. */
    public function downloadLink(ReportBatch $batch): RedirectResponse
    {
        abort_unless($batch->status === 'done', 404);

        return redirect(URL::temporarySignedRoute('results.batches.file', now()->addMinutes(10), ['batch' => $batch]));
    }

    public function file(ReportBatch $batch): Response
    {
        abort_unless($batch->status === 'done' && Storage::disk('local')->exists($batch->path), 404);

        return Storage::disk('local')->download($batch->path, 'report-cards-'.str($batch->classArm->label())->slug().'.pdf');
    }
}
