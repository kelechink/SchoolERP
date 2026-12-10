<?php

namespace App\Services\Results;

use App\Models\Enrollment;
use App\Models\Observation;
use App\Models\ResultComment;
use App\Models\ResultSummary;
use App\Models\School;
use App\Models\Score;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Models\TraitRating;
use App\Support\Qr;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Storage;

/** Everything one report card shows, gathered in one place for the PDF and the portal. */
class ReportCardData
{
    /** Resolves a student's outstanding fee balance in kobo (set by the fees module). */
    public static ?\Closure $balanceResolver = null;

    public function __construct(private CurrentSchool $current) {}

    public function build(Student $student, Term $term, bool $withImages = true): array
    {
        $school = $this->current->get();
        $enrollment = Enrollment::with('classArm.schoolClass.section.components', 'classArm.schoolClass.section.gradingScale.bands')
            ->where(['student_id' => $student->id, 'academic_session_id' => $term->academic_session_id])
            ->firstOrFail();
        $arm = $enrollment->classArm;
        $section = $arm->schoolClass->section;
        $components = $section->components;
        $design = ReportDesign::for($section);
        $observes = CurriculumProfiles::observes($section);

        $scores = Score::where(['student_id' => $student->id, 'term_id' => $term->id])->get()
            ->groupBy('subject_id');
        $results = SubjectResult::with('subject')->where(['student_id' => $student->id, 'term_id' => $term->id])->get()
            ->sortBy('subject.name');

        $subjects = $results->map(fn (SubjectResult $r) => [
            'name' => $r->subject->name,
            'components' => $components->map(fn ($c) => optional($scores->get($r->subject_id)?->firstWhere('assessment_component_id', $c->id))->value)->all(),
            'total' => (float) $r->total,
            'grade' => $r->grade,
            'remark' => $r->remark,
            'position' => $r->position,
            'class_average' => (float) $r->class_average,
            'class_highest' => (float) $r->class_highest,
            'class_lowest' => (float) $r->class_lowest,
        ])->values()->all();

        $summary = ResultSummary::where(['student_id' => $student->id, 'term_id' => $term->id])->first();
        $comment = ResultComment::where(['student_id' => $student->id, 'term_id' => $term->id])->first();
        $traits = TraitRating::where(['student_id' => $student->id, 'term_id' => $term->id])->get()->groupBy('domain');
        $verifyUrl = $summary?->verify_code ? self::schoolUrl($school, route('results.verify', $summary->verify_code, false)) : null;
        $balance = self::$balanceResolver ? (self::$balanceResolver)($student, $term) : null;

        $observations = $observes
            ? Observation::with('subject')->where(['student_id' => $student->id, 'term_id' => $term->id])->get()
                ->sortBy('subject.name')->map(fn ($o) => ['subject' => $o->subject->name, 'descriptor' => $o->descriptor, 'note' => $o->note])->values()->all()
            : [];

        return [
            'design' => $design,
            'observes' => $observes,
            'observations' => $observations,
            'scaleBands' => $observes ? $section->gradingScale->bands->map(fn ($b) => ['grade' => $b->grade, 'remark' => $b->remark])->all() : [],
            'signatureImages' => collect($design->signatures)->map(fn ($s) => $withImages ? $this->dataUri($s['image'] ?? null) : null)->all(),
            'school' => $school,
            'student' => $student,
            'term' => $term->loadMissing('academicSession'),
            'arm' => $arm,
            'components' => $components,
            'subjects' => $subjects,
            'summary' => $summary,
            'comment' => $comment,
            'traits' => $traits,
            'traitScale' => config('figureedu.trait_scale'),
            'positionsEnabled' => (bool) $school->setting('positions_enabled'),
            'balanceKobo' => $balance,
            'verifyUrl' => $verifyUrl,
            'qr' => $withImages && $verifyUrl ? Qr::dataUri($verifyUrl) : null,
            'logo' => $withImages ? $this->dataUri($school->logo_path) : null,
            'photo' => $withImages ? $this->dataUri($student->photo_path) : null,
        ];
    }

    private function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk('local')->mimeType($path).';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    /** Absolute URL on the school's own host, so it is right from queued jobs too. */
    public static function schoolUrl(School $school, string $path): string
    {
        $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$school->platformHost().$path;
    }
}
