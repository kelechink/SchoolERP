<?php

namespace App\Jobs;

use App\Models\ReportBatch;
use App\Models\ResultSummary;
use App\Models\School;
use App\Models\Student;
use App\Services\Results\ReportCardData;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Bulk report cards for one arm: one PDF, one page per student, stored
 * under the school's folder. Runs on the database queue (cron worker).
 */
class GenerateReportCards implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public int $schoolId, public int $batchId) {}

    public function handle(CurrentSchool $current, ReportCardData $data): void
    {
        $school = School::findOrFail($this->schoolId);

        $current->run($school, function () use ($data) {
            $batch = ReportBatch::with(['term', 'classArm.schoolClass'])->findOrFail($this->batchId);
            $batch->update(['status' => 'running']);

            try {
                $studentIds = ResultSummary::where(['term_id' => $batch->term_id, 'class_arm_id' => $batch->class_arm_id])->pluck('student_id');
                $students = Student::whereIn('id', $studentIds)->orderBy('last_name')->orderBy('first_name')->get();

                $cards = $students->map(fn ($s) => $data->build($s, $batch->term))->all();

                $pdf = Pdf::loadView('pdf.report-cards', ['cards' => $cards])->setPaper('a4');
                $path = 'schools/'.$batch->school_id.'/reports/'.$batch->ulid.'.pdf';
                Storage::disk('local')->put($path, $pdf->output());

                $batch->update(['status' => 'done', 'path' => $path, 'count' => count($cards)]);
            } catch (\Throwable $e) {
                $batch->update(['status' => 'failed', 'error' => $e->getMessage()]);

                throw $e;
            }
        });
    }
}
