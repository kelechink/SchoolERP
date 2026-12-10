<?php

namespace Tests\Feature\Results;

use App\Models\ResultSummary;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Services\Results\ReportCardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YearSummaryTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private function seedYear(array $mathsTotals, array $termAverages): array
    {
        return $this->inSchool($this->school, function () use ($mathsTotals, $termAverages) {
            $terms = Term::where('academic_session_id', $this->term->academic_session_id)->orderBy('number')->get();
            foreach ($terms as $i => $term) {
                if ($mathsTotals[$i] !== null) {
                    SubjectResult::create(['term_id' => $term->id, 'class_arm_id' => $this->arm->id, 'subject_id' => $this->maths->id, 'student_id' => $this->students[0]->id,
                        'total' => $mathsTotals[$i], 'grade' => 'B', 'position' => 1, 'class_average' => 50, 'class_highest' => 90, 'class_lowest' => 10]);
                }
                SubjectResult::create(['term_id' => $term->id, 'class_arm_id' => $this->arm->id, 'subject_id' => $this->english->id, 'student_id' => $this->students[0]->id,
                    'total' => 60, 'grade' => 'B', 'position' => 1, 'class_average' => 50, 'class_highest' => 90, 'class_lowest' => 10]);
                ResultSummary::create(['term_id' => $term->id, 'class_arm_id' => $this->arm->id, 'student_id' => $this->students[0]->id, 'total' => 1, 'average' => $termAverages[$i], 'subjects_count' => 2, 'position' => $i + 1, 'out_of' => 3]);
            }

            return $terms->all();
        });
    }

    public function test_the_last_terms_report_shows_every_term_the_year_average_and_promotion(): void
    {
        $this->buildClass();
        $this->school->putSettings(['positions_enabled' => true]);
        $terms = $this->seedYear([70, null, 80], [65, 55, 70]);

        $html = $this->inSchool($this->school, function () use ($terms) {
            $card = app(ReportCardData::class)->build($this->students[0], end($terms), false);
            $this->assertSame([70.0, null, 80.0], collect($card['year']['subjects'])->firstWhere('name', 'Mathematics')['totals']);
            $this->assertSame(75.0, collect($card['year']['subjects'])->firstWhere('name', 'Mathematics')['average']); // a missed term is left out
            $this->assertSame(63.33, $card['year']['average']);
            $this->assertSame('Promoted to JSS 2', $card['year']['promotion']);

            // Not on earlier terms.
            $this->assertNull(app(ReportCardData::class)->build($this->students[0], $terms[0], false)['year']);

            return view('pdf.report-cards', ['cards' => [$card]])->render();
        });
        $this->assertStringContainsString('Whole-year summary', $html);
        $this->assertStringContainsString('63.33', $html);
        $this->assertStringContainsString('2 of 3', $html);
        $this->assertStringContainsString('Promoted to JSS 2', $html);
    }

    public function test_below_the_pass_mark_and_switched_off_in_the_design(): void
    {
        $this->buildClass();
        $terms = $this->seedYear([30, 30, 30], [30, 35, 32]);
        $this->inSchool($this->school, function () use ($terms) {
            $this->assertStringContainsString('Below the pass mark for promotion (40)', app(ReportCardData::class)->build($this->students[0], end($terms), false)['year']['promotion']);
            $section = $this->arm->schoolClass->section;
            $section->update(['report_design' => ['preset' => 'classic', 'year_summary' => false]]);
            $this->assertNull(app(ReportCardData::class)->build($this->students[0]->fresh(), end($terms), false)['year']);
        });
    }
}
