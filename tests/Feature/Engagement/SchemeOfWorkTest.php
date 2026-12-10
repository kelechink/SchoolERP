<?php

namespace Tests\Feature\Engagement;

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\LessonNote;
use App\Models\SchemeOfWork;
use App\Models\Staff;
use App\Models\User;
use App\Services\Teaching\LessonPlanning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

/**
 * The maths teacher is in the Sciences department, headed by Mr Head (a
 * teacher too). The English teacher is in Languages, which he does not head.
 */
class SchemeOfWorkTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private User $hod;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildClass();
        $this->hod = $this->schoolUser($this->school, 'subject_teacher');
        $this->inSchool($this->school, function () {
            $head = Staff::create(['staff_no' => 'H1', 'first_name' => 'Mr', 'last_name' => 'Head']);
            $head->user()->associate($this->hod)->save();
            $sciences = Department::firstOrCreate(['name' => 'Sciences']);
            $sciences->update(['head_staff_id' => $head->id]);
            $languages = Department::firstOrCreate(['name' => 'Languages']);
            $languages->update(['head_staff_id' => null]);
            Staff::where('user_id', $this->mathsTeacher->id)->update(['department_id' => $sciences->id]);
            Staff::where('user_id', $this->englishTeacher->id)->update(['department_id' => $languages->id]);
            $head->update(['department_id' => $sciences->id]);
            $this->term->update(['starts_on' => '2026-09-07', 'ends_on' => '2026-12-11']);
        });
    }

    private function scheme(): SchemeOfWork
    {
        return $this->inSchool($this->school, fn () => SchemeOfWork::sole());
    }

    public function test_a_teacher_plans_the_term_and_the_head_of_department_approves_it(): void
    {
        $pair = $this->arm->school_class_id.'|'.$this->maths->id;
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->get(route('schemes.index'))->assertOk()->assertSee('Not started');

        // Only for what they teach.
        $this->post(route('schemes.store'), ['pair' => $this->arm->school_class_id.'|'.$this->english->id])->assertForbidden();
        $this->post(route('schemes.store'), ['pair' => $pair])->assertRedirect();
        $scheme = $this->scheme();
        $this->get(route('schemes.show', $scheme))->assertOk()->assertSee('Week 14')->assertDontSee('Week 15');

        $this->put(route('schemes.update', $scheme), ['action' => 'submit', 'weeks' => [1 => ['topic' => '']]])->assertSessionHasErrors('weeks');
        $this->put(route('schemes.update', $scheme), ['action' => 'submit', 'weeks' => [
            1 => ['topic' => 'Whole numbers', 'objectives' => 'Count and order to a million'],
            2 => ['topic' => 'Fractions', 'objectives' => 'Halves and quarters'],
            20 => ['topic' => 'Beyond the term'],
        ]])->assertRedirect(route('schemes.index'));
        $this->assertSame('submitted', $this->scheme()->status);
        $this->assertSame(2, $this->inSchool($this->school, fn () => $this->scheme()->weeks()->count()));
        $this->put(route('schemes.update', $scheme), ['weeks' => [1 => ['topic' => 'Changed']]])->assertForbidden();

        // The English teacher's head is someone else; neither they nor the author can approve.
        $this->post(route('schemes.review', $scheme), ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->englishTeacher)->get(route('schemes.show', $scheme))->assertForbidden();

        // The head of Sciences sees it waiting, returns it, then approves the corrected one.
        $this->actingAs($this->hod)->get(route('schemes.index'))->assertOk()->assertSee('Waiting for your review')->assertSee('Mathematics');
        $this->post(route('schemes.review', $scheme), ['status' => 'returned'])->assertSessionHasErrors('review_note');
        $this->post(route('schemes.review', $scheme), ['status' => 'returned', 'review_note' => 'Add revision in week 13'])->assertRedirect();
        $this->actingAs($this->mathsTeacher)->get(route('schemes.show', $scheme))->assertSee('Add revision in week 13');
        $this->put(route('schemes.update', $scheme), ['action' => 'submit', 'weeks' => [
            1 => ['topic' => 'Whole numbers'], 2 => ['topic' => 'Fractions', 'objectives' => 'Halves and quarters'], 13 => ['topic' => 'Revision'],
        ]])->assertRedirect();
        $this->actingAs($this->hod)->post(route('schemes.review', $scheme), ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $this->scheme()->status);

        // Week 2's lesson note form is filled from the scheme, and the note records its week.
        $this->travelTo(Carbon::parse('2026-09-15 09:00', 'Africa/Lagos'));
        $this->actingAs($this->mathsTeacher)->get(route('lesson-notes.index'))->assertOk()->assertSee('Fractions');
        $this->post(route('lesson-notes.store'), ['pair' => $pair, 'week_starting' => '2026-09-14', 'topic' => 'Fractions', 'content' => 'Paper folding'])->assertSessionHas('status');
        $note = $this->inSchool($this->school, fn () => LessonNote::sole());
        $this->assertSame(2, $note->week_no);

        // The head of department reviews weekly notes from their team too.
        $this->actingAs($this->hod)->get(route('lesson-notes.show', $note))->assertOk()->assertSee('Scheme of work, week 2');
        $this->post(route('lesson-notes.review', $note), ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $this->inSchool($this->school, fn () => $note->fresh()->status));
    }

    public function test_next_session_starts_from_last_sessions_approved_scheme(): void
    {
        $this->inSchool($this->school, function () {
            $teacher = Staff::where('user_id', $this->mathsTeacher->id)->first();
            $session = AcademicSession::create(['name' => '2025/2026', 'starts_on' => '2025-09-08', 'ends_on' => '2026-07-24', 'is_current' => false]);
            $old = $session->terms()->create(['number' => 1, 'name' => 'First Term', 'starts_on' => '2025-09-08', 'ends_on' => '2025-12-12', 'is_current' => false]);
            SchemeOfWork::create(['term_id' => $old->id, 'school_class_id' => $this->arm->school_class_id, 'subject_id' => $this->maths->id, 'staff_id' => $teacher->id, 'status' => 'approved'])
                ->weeks()->create(['week' => 1, 'topic' => 'Number bases']);
        });
        $this->onSchool($this->school)->actingAs($this->mathsTeacher)
            ->post(route('schemes.store'), ['pair' => $this->arm->school_class_id.'|'.$this->maths->id, 'copy' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'last session'));
        $current = $this->inSchool($this->school, fn () => SchemeOfWork::where('term_id', $this->term->id)->sole());
        $this->assertSame('Number bases', $this->inSchool($this->school, fn () => $current->weeks()->first()->topic));
        $this->assertSame('draft', $current->status);
    }

    public function test_term_weeks_come_from_the_term_dates(): void
    {
        $planning = app(LessonPlanning::class);
        $this->assertSame(14, $planning->weeksIn($this->term->fresh()));
        $this->assertSame(1, $planning->weekOf($this->term->fresh(), Carbon::parse('2026-09-09')));
        $this->assertSame(3, $planning->weekOf($this->term->fresh(), Carbon::parse('2026-09-21')));
        $this->assertNull($planning->weekOf($this->term->fresh(), Carbon::parse('2027-01-20')));
    }
}
