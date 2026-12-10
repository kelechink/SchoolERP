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

    /** Common ways Nigerian schools share the 100 marks between CA and exam. */
    public const FORMULAS = [
        'ca40' => ['CA 40, exam 60 (two CAs of 20)', [['1st CA', 20, false], ['2nd CA', 20, false], ['Exam', 60, true]]],
        'ca30' => ['CA 30, exam 70 (two CAs of 15)', [['1st CA', 15, false], ['2nd CA', 15, false], ['Exam', 70, true]]],
        'ca3x10' => ['CA 30, exam 70 (three CAs of 10)', [['1st CA', 10, false], ['2nd CA', 10, false], ['3rd CA', 10, false], ['Exam', 70, true]]],
        'mixed40' => ['Test, assignment, project, mid-term, exam (10/10/10/10/60)', [['Test', 10, false], ['Assignment', 10, false], ['Project', 10, false], ['Mid-term', 10, false], ['Exam', 60, true]]],
        'ca50' => ['CA 50, exam 50', [['1st CA', 25, false], ['2nd CA', 25, false], ['Exam', 50, true]]],
    ];

    /**
     * What schools call each stage. The key is the standard stage; a school
     * can still rename any class by hand afterwards.
     */
    public const NAMING = [
        'nigerian' => ['label' => 'Nigerian (Primary 1, JSS 1, SSS 1)', 'names' => []],
        'basic' => ['label' => 'UBE basic (Basic 1–9, SS 1–3)', 'names' => [
            'Primary 1' => 'Basic 1', 'Primary 2' => 'Basic 2', 'Primary 3' => 'Basic 3', 'Primary 4' => 'Basic 4',
            'Primary 5' => 'Basic 5', 'Primary 6' => 'Basic 6', 'JSS 1' => 'Basic 7', 'JSS 2' => 'Basic 8',
            'JSS 3' => 'Basic 9', 'SSS 1' => 'SS 1', 'SSS 2' => 'SS 2', 'SSS 3' => 'SS 3',
        ]],
        'british' => ['label' => 'British (Reception, Year 1–12)', 'names' => [
            'Pre-Nursery' => 'Nursery', 'Nursery 1' => 'Pre-Reception', 'Nursery 2' => 'Reception',
            'Primary 1' => 'Year 1', 'Primary 2' => 'Year 2', 'Primary 3' => 'Year 3', 'Primary 4' => 'Year 4',
            'Primary 5' => 'Year 5', 'Primary 6' => 'Year 6', 'JSS 1' => 'Year 7', 'JSS 2' => 'Year 8',
            'JSS 3' => 'Year 9', 'SSS 1' => 'Year 10', 'SSS 2' => 'Year 11', 'SSS 3' => 'Year 12',
        ]],
        'grade' => ['label' => 'American (KG, Grade 1–12)', 'names' => [
            'Creche' => 'Toddlers', 'Pre-Nursery' => 'Pre-K', 'Nursery 1' => 'KG 1', 'Nursery 2' => 'KG 2',
            'Primary 1' => 'Grade 1', 'Primary 2' => 'Grade 2', 'Primary 3' => 'Grade 3', 'Primary 4' => 'Grade 4',
            'Primary 5' => 'Grade 5', 'Primary 6' => 'Grade 6', 'JSS 1' => 'Grade 7', 'JSS 2' => 'Grade 8',
            'JSS 3' => 'Grade 9', 'SSS 1' => 'Grade 10', 'SSS 2' => 'Grade 11', 'SSS 3' => 'Grade 12',
        ]],
        'primary_year' => ['label' => 'Primary / Year (Primary 1–6, Year 7–12)', 'names' => [
            'JSS 1' => 'Year 7', 'JSS 2' => 'Year 8', 'JSS 3' => 'Year 9', 'SSS 1' => 'Year 10', 'SSS 2' => 'Year 11', 'SSS 3' => 'Year 12',
        ]],
    ];

    public static function nameFor(string $standardKey, string $style): string
    {
        return self::NAMING[$style]['names'][$standardKey] ?? $standardKey;
    }

    /** @return list<array{0: string, 1: int, 2: bool}> */
    public static function formula(string $key): array
    {
        return (self::FORMULAS[$key] ?? self::FORMULAS['ca40'])[1];
    }

    /**
     * @param  list<string>  $sections  section codes to create
     * @param  list<string>  $arms  arm names for every class, e.g. ['A', 'B']
     */
    public function apply(array $sections, array $arms = ['A'], ?int $sessionStartYear = null, string $naming = 'nigerian', string $formula = 'ca40'): void
    {
        DB::transaction(function () use ($sections, $arms, $sessionStartYear, $naming, $formula) {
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
                    foreach (self::formula($formula) as $i => [$cName, $max, $isExam]) {
                        AssessmentComponent::create([
                            'section_id' => $section->id, 'name' => $cName, 'max_score' => $max,
                            'is_exam' => $isExam, 'sort' => $i + 1,
                        ]);
                    }
                }

                $subjectIds = collect(self::SUBJECTS[$code])
                    ->mapWithKeys(fn ($s) => [Subject::firstOrCreate(['name' => $s])->id => $s]);

                foreach ($classes as $className) {
                    $class = SchoolClass::where('standard_key', $className)->first()
                        ?? SchoolClass::firstOrCreate(['name' => self::nameFor($className, $naming)], [
                            'standard_key' => $className,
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

    /**
     * Renames every standard class to the chosen style. Classes a school
     * named by hand outside the standard stages are left alone.
     *
     * @return int classes renamed
     */
    public function rename(string $style): int
    {
        $renamed = 0;

        DB::transaction(function () use ($style, &$renamed) {
            $classes = SchoolClass::whereNotNull('standard_key')->get();
            // Two passes so swapping names (e.g. Year 7 ↔ JSS 1) never clashes on the unique index.
            foreach ($classes as $class) {
                $class->update(['name' => '~'.$class->id]);
            }
            foreach ($classes as $class) {
                $name = self::nameFor($class->standard_key, $style);
                $taken = SchoolClass::where('name', $name)->whereKeyNot($class->id)->exists();
                $class->update(['name' => $taken ? $class->standard_key : $name]);
                $renamed++;
            }
        });

        return $renamed;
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
