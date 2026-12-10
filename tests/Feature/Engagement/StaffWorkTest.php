<?php

namespace Tests\Feature\Engagement;

use App\Models\Assignment;
use App\Models\Department;
use App\Models\Guardian;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\Message;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

class StaffWorkTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(7, 20)->utc());
        $this->buildClass();
    }

    private function staffOf($user): Staff
    {
        return $this->inSchool($this->school, fn () => Staff::where('user_id', $user->id)->sole());
    }

    public function test_teachers_set_assignments_only_for_what_they_teach_and_parents_are_told(): void
    {
        $this->inSchool($this->school, function () {
            $g = Guardian::create(['name' => 'Mrs Test', 'phone' => '+2348031111111']);
            $this->students[0]->guardians()->attach($g->id, ['relationship' => 'mother', 'is_primary' => true, 'school_id' => $this->school->id]);
        });
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->get(route('assignments.index'))->assertOk();

        $this->post(route('assignments.store'), ['pair' => $this->arm->ulid.'|'.$this->english->ulid, 'title' => 'Essay'])->assertForbidden();
        $this->post(route('assignments.store'), ['pair' => $this->arm->ulid.'|'.$this->maths->ulid, 'title' => 'Fractions p.12', 'due_on' => today()->addDays(3)->toDateString(), 'notify' => '1'])
            ->assertSessionHas('status');

        $this->inSchool($this->school, function () {
            $this->assertSame('Fractions p.12', Assignment::sole()->title);
            $this->assertStringContainsString('Fractions p.12', Message::where('kind', 'assignment')->sole()->body);
        });
    }

    public function test_the_department_head_decides_leave_but_never_their_own(): void
    {
        $head = $this->englishTeacher;
        $this->inSchool($this->school, function () use ($head) {
            $dept = Department::where('name', 'Sciences')->sole();
            $dept->update(['head_staff_id' => $this->staffOf($head)->id]);
            Staff::whereIn('user_id', [$head->id, $this->mathsTeacher->id])->update(['department_id' => $dept->id]);
        });

        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->post(route('leave.store'), ['type' => 'sick', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addDay()->toDateString()])->assertSessionHas('status');
        $leave = $this->inSchool($this->school, fn () => LeaveRequest::sole());
        $this->post(route('leave.decide', $leave), ['decision' => 'approved'])->assertForbidden();

        $this->actingAs($head)->get(route('leave.index'))->assertOk()->assertSee('M Teacher');
        $this->post(route('leave.decide', $leave), ['decision' => 'approved'])->assertSessionHas('status');
        $this->assertSame('approved', $this->inSchool($this->school, fn () => $leave->fresh()->status));

        // The head's own request goes to someone with leave.approve.
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => today()->addWeek()->toDateString(), 'ends_on' => today()->addWeek()->toDateString()]);
        $own = $this->inSchool($this->school, fn () => LeaveRequest::latest('id')->first());
        $this->post(route('leave.decide', $own), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->schoolUser($this->school, 'principal'))->post(route('leave.decide', $own), ['decision' => 'declined'])->assertSessionHas('status');
    }

    public function test_lesson_notes_go_through_review(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $pair = $this->arm->school_class_id.'|'.$this->maths->id;
        $this->post(route('lesson-notes.store'), ['pair' => $this->arm->school_class_id.'|'.$this->english->id, 'week_starting' => today()->toDateString(), 'topic' => 'X', 'content' => 'Y'])->assertForbidden();
        $this->post(route('lesson-notes.store'), ['pair' => $pair, 'week_starting' => today()->toDateString(), 'topic' => 'Fractions', 'content' => 'Halves and quarters'])->assertSessionHas('status');
        $note = $this->inSchool($this->school, fn () => LessonNote::sole());

        $this->post(route('lesson-notes.review', $note), ['status' => 'approved'])->assertForbidden();

        $principal = $this->schoolUser($this->school, 'principal');
        $this->actingAs($principal)->post(route('lesson-notes.review', $note), ['status' => 'returned'])->assertSessionHasErrors('review_note');
        $this->post(route('lesson-notes.review', $note), ['status' => 'returned', 'review_note' => 'Add an activity'])->assertRedirect();

        $this->actingAs($this->mathsTeacher)->get(route('lesson-notes.show', $note))->assertOk()->assertSee('Add an activity');
        $this->put(route('lesson-notes.update', $note), ['topic' => 'Fractions', 'content' => 'Halves, quarters and a paper-folding activity'])->assertRedirect();
        $this->assertSame('submitted', $this->inSchool($this->school, fn () => $note->fresh()->status));

        $this->actingAs($principal)->post(route('lesson-notes.review', $note), ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $this->inSchool($this->school, fn () => $note->fresh()->status));
        $this->actingAs($this->englishTeacher)->get(route('lesson-notes.show', $note))->assertForbidden();
    }

    public function test_staff_clock_in_and_out_and_lateness_is_recorded(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->post(route('staff-attendance.clock'))->assertSessionHas('status', 'Clocked in at 07:20.');
        $this->travel(8)->hours();
        $this->post(route('staff-attendance.clock'))->assertSessionHas('status', 'Clocked out at 15:20.');

        $this->actingAs($this->englishTeacher);
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(8, 10)->utc());
        $this->post(route('staff-attendance.clock'))->assertSessionHas('status', 'Clocked in at 08:10 (late).');

        $this->inSchool($this->school, function () {
            $this->assertSame(['present', 'late'], StaffAttendance::orderBy('id')->pluck('status')->all());
        });
        $this->get(route('staff-attendance.sheet'))->assertForbidden();
        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('staff-attendance.sheet'))->assertOk()->assertSee('08:10');
    }
}
