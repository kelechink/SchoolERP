<?php

namespace Tests\Feature\Results;

use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\ScoreAudit;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\SyncReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoreEntryTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
    }

    private function saveCell($subject, $student, $column, $value, ?string $reason = null)
    {
        return $this->postJson(route('results.grid.save', [$this->arm, $subject]), [
            'student' => $student->ulid, 'component' => $column->id, 'value' => $value, 'reason' => $reason,
        ]);
    }

    public function test_teacher_saves_a_score_in_their_own_subject(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->get(route('results.grid', [$this->arm, $this->maths]))->assertOk()->assertSee('Ada');
        $this->saveCell($this->maths, $this->students[0], $this->columns[0], 17.5)->assertOk()->assertJson(['ok' => true, 'value' => 17.5]);

        $this->assertSame(17.5, (float) $this->inSchool($this->school, fn () => Score::first()->value));
    }

    public function test_a_subject_teacher_cannot_edit_another_teachers_subject(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->get(route('results.grid', [$this->arm, $this->english]))->assertForbidden();
        $this->saveCell($this->english, $this->students[0], $this->columns[0], 10)
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame(0, $this->inSchool($this->school, fn () => Score::count()));
    }

    public function test_scores_outside_the_column_range_are_rejected(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->saveCell($this->maths, $this->students[0], $this->columns[0], 21)->assertStatus(422);
        $this->saveCell($this->maths, $this->students[0], $this->columns[0], -1)->assertStatus(422);
        $this->saveCell($this->maths, $this->students[0], $this->columns[2], 'abc')->assertStatus(422);
        $this->saveCell($this->maths, $this->students[0], $this->columns[2], 60)->assertOk();
    }

    public function test_a_student_from_another_class_is_rejected(): void
    {
        $other = $this->inSchool($this->school, fn () => Student::create(['admission_no' => 'X', 'first_name' => 'Out', 'last_name' => 'Sider', 'gender' => 'male', 'status' => 'active']));
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->saveCell($this->maths, $other, $this->columns[0], 10)->assertStatus(422);
    }

    public function test_changes_to_existing_scores_are_audited(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->saveCell($this->maths, $this->students[0], $this->columns[0], 10)->assertOk();
        $this->saveCell($this->maths, $this->students[0], $this->columns[0], 12)->assertOk();

        $audit = $this->inSchool($this->school, fn () => ScoreAudit::sole());
        $this->assertSame(10.0, (float) $audit->old_value);
        $this->assertSame(12.0, (float) $audit->new_value);
        $this->assertFalse($audit->after_publication);
    }

    public function test_published_scores_cannot_change_without_a_logged_reason(): void
    {
        $this->enter($this->mathsTeacher, $this->maths, $this->students[0], [10, 10, 40]);
        $this->inSchool($this->school, fn () => ResultPublication::for($this->term, $this->arm)->update(['status' => 'published']));

        // The subject teacher is locked out entirely.
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->saveCell($this->maths, $this->students[0], $this->columns[2], 50, 'typo')->assertStatus(422);

        // The principal needs a reason ...
        $this->actingAs($this->schoolUser($this->school, 'principal'));
        $this->saveCell($this->maths, $this->students[0], $this->columns[2], 50)->assertStatus(422)
            ->assertJsonFragment(['message' => 'Results are published: give a reason for this change.']);
        $this->assertSame(40.0, (float) $this->inSchool($this->school, fn () => Score::where('assessment_component_id', $this->columns[2]->id)->value('value')));

        // ... and the change is logged with it.
        $this->saveCell($this->maths, $this->students[0], $this->columns[2], 50, 'Exam script re-marked')->assertOk();
        $audit = $this->inSchool($this->school, fn () => ScoreAudit::where('after_publication', true)->sole());
        $this->assertSame('Exam script re-marked', $audit->reason);
        $this->assertSame(40.0, (float) $audit->old_value);
        $this->assertSame(50.0, (float) $audit->new_value);

        // Results were recomputed.
        $this->assertSame(70.0, (float) $this->inSchool($this->school, fn () => SubjectResult::sole()->total));
    }

    public function test_offline_sync_applies_each_change_once(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $change = [
            'client_id' => 'abc-123', 'arm' => $this->arm->ulid, 'subject' => $this->maths->ulid,
            'student' => $this->students[1]->ulid, 'component' => $this->columns[0]->id, 'value' => 15,
        ];

        $this->postJson(route('results.sync'), ['changes' => [$change]])->assertOk()
            ->assertJsonPath('results.0.outcome', 'applied');

        // Replaying the same change after a later edit must not overwrite it.
        $this->saveCell($this->maths, $this->students[1], $this->columns[0], 18)->assertOk();
        $this->postJson(route('results.sync'), ['changes' => [$change]])->assertOk()
            ->assertJsonPath('results.0.duplicate', true);

        $this->inSchool($this->school, function () {
            $this->assertSame(18.0, (float) Score::sole()->value);
            $this->assertSame(1, SyncReceipt::count());
        });
    }

    public function test_sync_reports_rejected_changes(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->postJson(route('results.sync'), ['changes' => [[
            'client_id' => 'x1', 'arm' => $this->arm->ulid, 'subject' => $this->english->ulid,
            'student' => $this->students[0]->ulid, 'component' => $this->columns[0]->id, 'value' => 5,
        ]]])->assertOk()->assertJsonPath('results.0.outcome', 'rejected');
    }

    public function test_results_home_lists_only_my_subjects(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->get(route('results.home'))->assertOk()
            ->assertSee('JSS 1 A · Mathematics')
            ->assertDontSee('English Studies');
    }

    public function test_parents_and_bursars_cannot_open_results(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'bursar'));
        $this->get(route('results.home'))->assertForbidden();
        $this->get(route('results.grid', [$this->arm, $this->maths]))->assertForbidden();
    }
}
