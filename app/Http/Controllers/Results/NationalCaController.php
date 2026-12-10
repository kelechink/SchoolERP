<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\AssessmentComponent;
use App\Models\ResultPublication;
use App\Models\SchoolClass;
use App\Models\Score;
use App\Models\SubjectResult;
use App\Models\Term;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Continuous assessment export for state and national bodies. Whatever a
 * school calls its classes (Year 7, Grade 6, JSS 1), each class's national
 * code maps it to the stage the body expects.
 */
class NationalCaController extends Controller
{
    public function index(Request $request): View
    {
        $term = BroadsheetController::term($request);

        return view('results.national-ca', [
            'term' => $term,
            'terms' => Term::with('academicSession')->orderByDesc('starts_on')->limit(9)->get(),
            'classes' => SchoolClass::with('section')->orderBy('level')->get(),
            'published' => ResultPublication::where(['term_id' => $term->id, 'status' => 'published'])->count(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $term = BroadsheetController::term($request);
        $classIds = SchoolClass::whereNotNull('national_code')->where('national_code', '!=', '')
            ->when($request->filled('class'), fn ($q) => $q->where('ulid', $request->string('class')))
            ->pluck('id');
        $exam = AssessmentComponent::where('is_exam', true)->pluck('id')->flip();

        $results = SubjectResult::with(['subject', 'student', 'classArm.schoolClass'])
            ->where('term_id', $term->id)
            ->whereHas('classArm', fn ($q) => $q->whereIn('school_class_id', $classIds))
            ->get()
            ->sortBy(fn ($r) => [$r->classArm->schoolClass->level, $r->classArm->name, $r->student->last_name, $r->student->first_name, $r->subject->name]);

        $scores = Score::where('term_id', $term->id)->whereIn('student_id', $results->pluck('student_id')->unique())->whereNotNull('value')->get()
            ->groupBy(fn ($s) => $s->student_id.'|'.$s->subject_id);

        activity()->event('exported')->withProperties(['term' => $term->name, 'rows' => $results->count()])->log('National CA exported');

        return response()->streamDownload(function () use ($results, $scores, $exam, $term) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Session', 'Term', 'National class code', 'School class', 'Arm', 'Admission no', 'Surname', 'First name', 'Gender', 'Subject', 'Subject code', 'CA', 'Exam', 'Total', 'Grade']);
            foreach ($results as $r) {
                $cells = $scores->get($r->student_id.'|'.$r->subject_id, collect());
                $examScore = $cells->filter(fn ($s) => $exam->has($s->assessment_component_id))->sum('value');
                fputcsv($out, [
                    $term->academicSession->name, $term->name, $r->classArm->schoolClass->national_code, $r->classArm->schoolClass->name, $r->classArm->name,
                    $r->student->admission_no, $r->student->last_name, $r->student->first_name, strtoupper(substr((string) $r->student->gender, 0, 1)),
                    $r->subject->name, $r->subject->code ?? '', round((float) $r->total - $examScore, 2), round($examScore, 2), (float) $r->total, $r->grade,
                ]);
            }
            fclose($out);
        }, 'national-ca-'.str($term->academicSession->name.' '.$term->name)->slug().'.csv', ['Content-Type' => 'text/csv']);
    }
}
