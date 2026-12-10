<?php

namespace App\Services\Results;

use App\Models\AssessmentComponent;
use App\Models\GradingScale;
use App\Models\Score;
use App\Models\Section;
use App\Services\StandardStructure;
use Illuminate\Support\Facades\DB;

/**
 * Ready-made curriculum profiles for a section: grading scale, how the 100
 * marks are shared, report layout and whether teachers record scores or
 * descriptive observations. Everything stays editable afterwards.
 */
class CurriculumProfiles
{
    public const SCALES = [
        'waec' => ['WAEC (A1–F9)', 'score', StandardStructure::WAEC_BANDS],
        'standard' => ['A–F', 'score', StandardStructure::STANDARD_BANDS],
        'igcse' => ['IGCSE (A*–U)', 'score', [
            ['A*', 90, 100, 'Outstanding', 9], ['A', 80, 89.99, 'Excellent', 8], ['B', 70, 79.99, 'Very good', 7],
            ['C', 60, 69.99, 'Good', 6], ['D', 50, 59.99, 'Satisfactory', 5], ['E', 40, 49.99, 'Weak', 4],
            ['F', 30, 39.99, 'Poor', 3], ['G', 20, 29.99, 'Very poor', 2], ['U', 0, 19.99, 'Ungraded', 1],
        ]],
        'percentage' => ['Percentage', 'percentage', [
            ['A', 90, 100, 'Excellent', 4], ['B', 80, 89.99, 'Very good', 3], ['C', 70, 79.99, 'Good', 2],
            ['D', 60, 69.99, 'Fair', 1], ['F', 0, 59.99, 'Needs support', 0],
        ]],
        'eyfs' => ['Early years (Emerging/Expected/Exceeding)', 'descriptive', [
            ['Exceeding', 80, 100, 'Working beyond the expected level', null],
            ['Expected', 50, 79.99, 'Working at the expected level', null],
            ['Emerging', 0, 49.99, 'Not yet at the expected level', null],
        ]],
        'montessori' => ['Montessori (Presented/Practising/Mastered)', 'descriptive', [
            ['Mastered', 80, 100, 'Works independently and confidently', null],
            ['Practising', 40, 79.99, 'Repeating the work to build mastery', null],
            ['Presented', 0, 39.99, 'Introduced to the work', null],
        ]],
    ];

    public const PROFILES = [
        'nigerian' => ['label' => 'Nigerian (NERDC), A–F', 'scale' => 'standard', 'formula' => 'ca40', 'design' => 'classic',
            'description' => 'CA 40 / exam 60 with A–F grades. Primary and junior secondary.'],
        'nigerian_senior' => ['label' => 'Nigerian senior secondary (WAEC)', 'scale' => 'waec', 'formula' => 'ca40', 'design' => 'classic',
            'description' => 'WAEC-style A1–F9 grades, ready for SSCE prediction.'],
        'british' => ['label' => 'British (IGCSE, A*–U)', 'scale' => 'igcse', 'formula' => 'ca30', 'design' => 'modern',
            'description' => 'Year 1–13 schools and British-curriculum sections.'],
        'american' => ['label' => 'American (percentage and letter)', 'scale' => 'percentage', 'formula' => 'ca50', 'design' => 'modern',
            'description' => 'Shows each total as a percentage with a letter grade.'],
        'early_years' => ['label' => 'Early years (EYFS)', 'scale' => 'eyfs', 'formula' => null, 'design' => 'early_years',
            'description' => 'Teachers record Emerging, Expected or Exceeding with a short note instead of scores.'],
        'montessori' => ['label' => 'Montessori', 'scale' => 'montessori', 'formula' => null, 'design' => 'early_years',
            'description' => 'Presented, Practising or Mastered for each area of work, with observations.'],
    ];

    public static function scale(string $key): GradingScale
    {
        [$name, $type, $bands] = self::SCALES[$key];
        $scale = GradingScale::firstOrCreate(['name' => $name], ['type' => $type]);

        if ($scale->bands()->doesntExist()) {
            foreach ($bands as [$grade, $min, $max, $remark, $point]) {
                $scale->bands()->create(['grade' => $grade, 'min_score' => $min, 'max_score' => $max, 'remark' => $remark, 'point' => $point]);
            }
        }

        return $scale;
    }

    /** True when teachers record observations rather than scores. */
    public static function observes(?Section $section): bool
    {
        return $section?->gradingScale?->type === 'descriptive';
    }

    /**
     * Apply a profile. Columns that already hold scores are left alone, so a
     * change mid-term never rewrites recorded marks.
     *
     * @return string what changed, for the flash message
     */
    public static function apply(Section $section, string $key): string
    {
        $profile = self::PROFILES[$key];

        return DB::transaction(function () use ($section, $key, $profile) {
            $scale = self::scale($profile['scale']);
            $design = ReportDesign::normalise(['preset' => $profile['design']] + array_intersect_key($section->report_design ?? [], array_flip(['title', 'signatures', 'footer', 'photo'])));
            $section->update(['curriculum' => $key, 'grading_scale_id' => $scale->id, 'report_template' => $profile['design'], 'report_design' => $design]);

            $formula = $profile['formula'] ? StandardStructure::FORMULAS[$profile['formula']][1] : null;
            $hasScores = Score::whereIn('assessment_component_id', $section->components()->pluck('id'))->exists();
            if ($formula && ! $hasScores) {
                $section->components()->delete();
                foreach ($formula as $i => [$name, $max, $exam]) {
                    AssessmentComponent::create(['section_id' => $section->id, 'name' => $name, 'max_score' => $max, 'is_exam' => $exam, 'sort' => $i + 1]);
                }

                return "{$section->name} now uses the {$profile['label']} profile.";
            }

            return "{$section->name} now uses the {$profile['label']} profile".($formula && $hasScores ? '. Its CA and exam columns already hold scores, so they were kept.' : '.');
        });
    }
}
