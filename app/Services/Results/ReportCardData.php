<?php

namespace App\Services\Results;

use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Observation;
use App\Models\Promotion;
use App\Models\ResultComment;
use App\Models\ResultSummary;
use App\Models\School;
use App\Models\Score;
use App\Models\Section;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Models\TraitRating;
use App\Services\Session\Promoter;
use App\Support\Qr;
use App\Support\SchoolTraits;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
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

        $year = ! $observes && $design->year_summary ? $this->year($student, $term, $arm, $section, $results) : null;

        return [
            'year' => $year,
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
            'traitScale' => SchoolTraits::scale($school),
            'traitHeadings' => SchoolTraits::headings($school),
            'positionsEnabled' => (bool) $school->setting('positions_enabled'),
            'balanceKobo' => $balance,
            'verifyUrl' => $verifyUrl,
            'qr' => $withImages && $verifyUrl ? Qr::dataUri($verifyUrl) : null,
            'logo' => $withImages ? $this->dataUri($school->logo_path) : null,
            'photo' => $withImages ? $this->dataUri($student->photo_path) : null,
        ];
    }

    /**
     * On the session's last term: each subject's total in every term, the
     * year's average and grade, each term's average and position, and the
     * promotion decision (recorded, or what the pass mark gives).
     */
    private function year(Student $student, Term $term, ClassArm $arm, Section $section, Collection $current): ?array
    {
        $terms = Term::where('academic_session_id', $term->academic_session_id)->orderBy('number')->get();
        if ($terms->last()?->id !== $term->id || $terms->count() < 2) {
            return null;
        }
        $byTerm = SubjectResult::with('subject')->where('student_id', $student->id)->whereIn('term_id', $terms->pluck('id'))->get()->groupBy('subject_id');
        $scale = $section->gradingScale;

        $subjects = $byTerm->map(function (Collection $rows) use ($terms, $scale) {
            $totals = $terms->map(fn ($t) => optional($rows->firstWhere('term_id', $t->id))->total)->map(fn ($v) => $v === null ? null : (float) $v)->all();
            $present = array_filter($totals, fn ($v) => $v !== null);
            $average = $present ? round(array_sum($present) / count($present), 1) : null;

            return ['name' => $rows->first()->subject->name, 'totals' => $totals, 'average' => $average, 'grade' => $average !== null ? ($scale?->gradeFor($average)['grade'] ?? null) : null];
        })->sortBy('name')->values()->all();

        $summaries = ResultSummary::where('student_id', $student->id)->whereIn('term_id', $terms->pluck('id'))->get()->keyBy('term_id');
        $termRows = $terms->map(fn ($t) => ['name' => $t->name, 'average' => $summaries[$t->id]?->average, 'position' => $summaries[$t->id]?->position, 'out_of' => $summaries[$t->id]?->out_of])->all();
        $averages = collect($termRows)->pluck('average')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $yearAverage = $averages->isNotEmpty() ? round($averages->avg(), 2) : null;

        $recorded = Promotion::with('toArm.schoolClass')->where(['student_id' => $student->id, 'from_session_id' => $term->academic_session_id])->first();
        $class = $arm->schoolClass;
        $promotion = match (true) {
            $recorded !== null => match ($recorded->decision) {
                'promote' => 'Promoted to '.($recorded->toArm?->schoolClass?->name ?? 'the next class'),
                'repeat' => 'To repeat '.$class->name,
                'graduate' => 'Graduated',
                default => Promotion::DECISIONS[$recorded->decision] ?? null,
            },
            (bool) $class->is_final => 'Completed '.$class->name,
            $yearAverage === null => null,
            $yearAverage < app(Promoter::class)->passMark() => 'Below the pass mark for promotion ('.rtrim(rtrim(number_format(app(Promoter::class)->passMark(), 1), '0'), '.').')',
            default => ($next = $class->nextClass()) ? 'Promoted to '.$next->name : null,
        };

        return ['terms' => $terms->pluck('name')->all(), 'subjects' => $subjects, 'termRows' => $termRows, 'average' => $yearAverage, 'promotion' => $promotion];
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
