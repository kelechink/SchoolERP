<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\GradingScale;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The Nigerian profile: Creche to SSS 3, three terms, CA 40 / exam 60,
 * WAEC-style A1–F9 for senior secondary and A–F below. Every part can be
 * edited afterwards from the setup screens. Runs inside the current school.
 */
class StandardStructure
{
    public const SECTIONS = [
        'creche' => ['Creche', ['Creche']],
        'nursery' => ['Nursery', ['Pre-Nursery', 'Nursery 1', 'Nursery 2']],
        'primary' => ['Primary', ['Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6']],
        'jss' => ['Junior Secondary', ['JSS 1', 'JSS 2', 'JSS 3']],
        'sss' => ['Senior Secondary', ['SSS 1', 'SSS 2', 'SSS 3']],
    ];

    public const NATIONAL_CODES = [
        'Primary 1' => 'PRY1', 'Primary 2' => 'PRY2', 'Primary 3' => 'PRY3', 'Primary 4' => 'PRY4',
        'Primary 5' => 'PRY5', 'Primary 6' => 'PRY6', 'JSS 1' => 'JSS1', 'JSS 2' => 'JSS2', 'JSS 3' => 'JSS3',
        'SSS 1' => 'SSS1', 'SSS 2' => 'SSS2', 'SSS 3' => 'SSS3',
    ];

    public const SUBJECTS = [
        'creche' => ['Number Work', 'Letter Work', 'Rhymes and Songs', 'Social Habits', 'Creative Arts'],
        'nursery' => ['Numeracy', 'Literacy', 'Rhymes and Songs', 'Health Habits', 'Social Habits', 'Creative Arts', 'Basic Science'],
        'primary' => [
            'English Studies', 'Mathematics', 'Basic Science and Technology', 'Social and Citizenship Studies',
            'Christian Religious Studies', 'Islamic Studies', 'Cultural and Creative Arts', 'Nigerian Language',
            'Physical and Health Education', 'Pre-vocational Studies', 'Digital Technologies', 'French',
        ],
        'jss' => [
            'English Studies', 'Mathematics', 'Basic Science', 'Basic Technology', 'Social and Citizenship Studies',
            'Christian Religious Studies', 'Islamic Studies', 'Cultural and Creative Arts', 'Business Studies',
            'Nigerian Language', 'Physical and Health Education', 'Digital Technologies', 'French', 'History',
            'Agricultural Science',
        ],
        'sss' => [
            'English Language', 'Mathematics', 'Civic Education', 'Biology', 'Physics', 'Chemistry',
            'Further Mathematics', 'Economics', 'Government', 'Literature in English', 'Geography',
            'Christian Religious Studies', 'Islamic Studies', 'Financial Accounting', 'Commerce',
            'Agricultural Science', 'Digital Technologies', 'Data Processing',
        ],
    ];

    /** Electives at SSS (students take some, not all). */
    public const OPTIONAL = [
        'sss' => ['Physics', 'Chemistry', 'Further Mathematics', 'Government', 'Literature in English', 'Geography',
            'Christian Religious Studies', 'Islamic Studies', 'Financial Accounting', 'Commerce', 'Data Processing'],
        'jss' => ['Christian Religious Studies', 'Islamic Studies', 'French'],
        'primary' => ['Christian Religious Studies', 'Islamic Studies', 'French'],
    ];

    public const WAEC_BANDS = [
        ['A1', 75, 100, 'Excellent', 1], ['B2', 70, 74.99, 'Very good', 2], ['B3', 65, 69.99, 'Good', 3],
        ['C4', 60, 64.99, 'Credit', 4], ['C5', 55, 59.99, 'Credit', 5], ['C6', 50, 54.99, 'Credit', 6],
        ['D7', 45, 49.99, 'Pass', 7], ['E8', 40, 44.99, 'Pass', 8], ['F9', 0, 39.99, 'Fail', 9],
    ];

    public const STANDARD_BANDS = [
        ['A', 70, 100, 'Excellent', 5], ['B', 60, 69.99, 'Very good', 4], ['C', 50, 59.99, 'Good', 3],
        ['D', 45, 49.99, 'Fair', 2], ['E', 40, 44.99, 'Poor', 1], ['F', 0, 39.99, 'Fail', 0],
    ];

    /** CA 40 / exam 60 by default. */
    public const COMPONENTS = [['1st CA', 20, false], ['2nd CA', 20, false], ['Exam', 60, true]];

    /**
     * @param  list<string>  $sections  section codes to create
     * @param  list<string>  $arms  arm names for every class, e.g. ['A', 'B']
     */
    public function apply(array $sections, array $arms = ['A'], ?int $sessionStartYear = null): void
    {
        DB::transaction(function () use ($sections, $arms, $sessionStartYear) {
            $this->createSessionAndTerms($sessionStartYear ?? $this->defaultStartYear());

            $waec = $this->createScale('WAEC (A1–F9)', self::WAEC_BANDS);
            $standard = $this->createScale('Standard (A–F)', self::STANDARD_BANDS);

            $level = SchoolClass::max('level') ?? 0;
            $sort = 0;

            foreach (self::SECTIONS as $code => [$name, $classes]) {
                if (! in_array($code, $sections, true)) {
                    continue;
                }

                $section = Section::firstOrCreate(['code' => $code], [
                    'name' => $name,
                    'curriculum' => 'nigerian',
                    'grading_scale_id' => $code === 'sss' ? $waec->id : $standard->id,
                    'sort' => ++$sort,
                ]);

                if ($section->components()->doesntExist()) {
                    foreach (self::COMPONENTS as $i => [$cName, $max, $isExam]) {
                        AssessmentComponent::create([
                            'section_id' => $section->id, 'name' => $cName, 'max_score' => $max,
                            'is_exam' => $isExam, 'sort' => $i + 1,
                        ]);
                    }
                }

                $subjectIds = collect(self::SUBJECTS[$code])
                    ->mapWithKeys(fn ($s) => [Subject::firstOrCreate(['name' => $s])->id => $s]);

                foreach ($classes as $className) {
                    $class = SchoolClass::firstOrCreate(['name' => $className], [
                        'section_id' => $section->id,
                        'level' => ++$level,
                        'national_code' => self::NATIONAL_CODES[$className] ?? null,
                        'is_final' => $className === 'SSS 3',
                    ]);

                    foreach ($arms as $arm) {
                        ClassArm::firstOrCreate(['school_class_id' => $class->id, 'name' => $arm]);
                    }

                    $class->subjects()->syncWithoutDetaching($subjectIds->mapWithKeys(fn ($s, $id) => [$id => [
                        'school_id' => $class->school_id,
                        'is_optional' => in_array($s, self::OPTIONAL[$code] ?? [], true),
                    ]])->all());
                }
            }
        });
    }

    public function createSessionAndTerms(int $startYear): AcademicSession
    {
        $name = $startYear.'/'.($startYear + 1);
        $session = AcademicSession::firstOrCreate(['name' => $name], [
            'starts_on' => CarbonImmutable::create($startYear, 9, 8),
            'ends_on' => CarbonImmutable::create($startYear + 1, 7, 24),
        ]);

        $terms = [
            1 => ['First Term', [$startYear, 9, 8], [$startYear, 12, 18], [$startYear + 1, 1, 12]],
            2 => ['Second Term', [$startYear + 1, 1, 12], [$startYear + 1, 4, 2], [$startYear + 1, 4, 27]],
            3 => ['Third Term', [$startYear + 1, 4, 27], [$startYear + 1, 7, 24], [$startYear + 1, 9, 14]],
        ];

        foreach ($terms as $number => [$termName, $start, $end, $next]) {
            $session->terms()->firstOrCreate(['number' => $number], [
                'name' => $termName,
                'starts_on' => CarbonImmutable::create(...$start),
                'ends_on' => CarbonImmutable::create(...$end),
                'next_term_starts_on' => CarbonImmutable::create(...$next),
            ]);
        }

        if (AcademicSession::where('is_current', true)->doesntExist()) {
            $today = now();
            $term = $session->terms()->get()->first(fn ($t) => $today->between($t->starts_on, $t->ends_on))
                ?? $session->terms()->first();
            $term->makeCurrent();
        }

        return $session;
    }

    private function createScale(string $name, array $bands): GradingScale
    {
        $scale = GradingScale::firstOrCreate(['name' => $name], ['type' => 'score']);

        if ($scale->bands()->doesntExist()) {
            foreach ($bands as [$grade, $min, $max, $remark, $point]) {
                $scale->bands()->create([
                    'grade' => $grade, 'min_score' => $min,
                    'max_score' => $max, 'remark' => $remark, 'point' => $point,
                ]);
            }
        }

        return $scale;
    }

    private function defaultStartYear(): int
    {
        $now = now();

        return $now->month >= 8 ? $now->year : $now->year - 1;
    }
}
