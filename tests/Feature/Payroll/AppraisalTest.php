<?php

namespace Tests\Feature\Payroll;

use App\Models\Appraisal;
use App\Models\Department;
use App\Models\Message;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

class AppraisalTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildClass();
        $this->school->modules()->updateOrCreate(['module' => 'payroll'], ['enabled' => true]);
        $this->principal = $this->schoolUser($this->school, 'principal');
        $this->inSchool($this->school, function () {
            $this->term->update(['starts_on' => now()->subWeeks(4)->toDateString(), 'ends_on' => now()->addWeeks(8)->toDateString()]);
            $staff = Staff::where('user_id', $this->mathsTeacher->id)->first();
            $staff->update(['phone' => '08035550000']);
            StaffAttendance::create(['staff_id' => $staff->id, 'date' => now()->subDays(3)->toDateString(), 'status' => 'late']);
            StaffAttendance::create(['staff_id' => $staff->id, 'date' => now()->subDays(2)->toDateString(), 'status' => 'present']);
        });
    }

    private function staff(User $u): Staff
    {
        return $this->inSchool($this->school, fn () => Staff::where('user_id', $u->id)->first());
    }

    public function test_appraisal_is_written_shared_and_acknowledged(): void
    {
        $maths = $this->staff($this->mathsTeacher);
        $this->onSchool($this->school)->actingAs($this->principal)->get(route('appraisals.index'))->assertOk()->assertSee('M Teacher');
        $this->post(route('appraisals.open', $maths))->assertRedirect();
        $appraisal = $this->inSchool($this->school, fn () => Appraisal::sole());
        $this->get(route('appraisals.show', $appraisal))->assertOk()->assertSee('100% of 2 days · 1 late · 0 absent')->assertSee('0 of 1 class subjects');

        // The teacher can't see a draft; another teacher never can.
        $this->actingAs($this->mathsTeacher)->get(route('appraisals.show', $appraisal))->assertForbidden();
        $this->actingAs($this->englishTeacher)->get(route('appraisals.show', $appraisal))->assertForbidden();

        $all = array_fill_keys(array_keys(Appraisal::CRITERIA), 4);
        $this->actingAs($this->principal)->put(route('appraisals.update', $appraisal), ['ratings' => ['knowledge' => 5], 'action' => 'share'])->assertSessionHasErrors('ratings');
        $this->put(route('appraisals.update', $appraisal), ['ratings' => ['knowledge' => 5] + $all, 'strengths' => 'Clear explanations', 'action' => 'share'])->assertRedirect();
        $appraisal = $appraisal->fresh();
        $this->assertSame('shared', $appraisal->status);
        $this->assertEquals(4.1, $appraisal->overall);
        $this->assertSame(1, $appraisal->indicators['days_late']);
        $this->assertTrue($this->inSchool($this->school, fn () => Message::where('to', '+2348035550000')->exists()));

        $this->actingAs($this->mathsTeacher)->get(route('appraisals.index'))->assertSee('Please read and acknowledge');
        $this->get(route('appraisals.show', $appraisal))->assertOk()->assertSee('Clear explanations');
        $this->put(route('appraisals.update', $appraisal), ['ratings' => $all])->assertForbidden(); // not your own
        $this->post(route('appraisals.acknowledge', $appraisal), ['staff_comment' => 'Thank you'])->assertRedirect();
        $this->assertSame('acknowledged', $appraisal->fresh()->status);
    }

    public function test_heads_of_department_appraise_their_team_and_queries_get_answers(): void
    {
        $maths = $this->staff($this->mathsTeacher);
        $english = $this->staff($this->englishTeacher);
        $this->inSchool($this->school, function () use ($maths, $english) {
            $dept = Department::firstOrCreate(['name' => 'Sciences']);
            $dept->update(['head_staff_id' => $english->id]);
            $maths->update(['department_id' => $dept->id]);
        });
        // The English teacher heads Sciences: they can appraise the maths teacher, not the other way round.
        $this->onSchool($this->school)->actingAs($this->englishTeacher)->post(route('appraisals.open', $maths))->assertRedirect();
        $this->actingAs($this->mathsTeacher)->post(route('appraisals.open', $english))->assertForbidden();

        $this->actingAs($this->englishTeacher)->post(route('queries.store'), ['staff_id' => $maths->id, 'kind' => 'query', 'subject' => 'Late scores', 'details' => 'Explain why first CA scores are late.'])->assertRedirect();
        $query = $this->inSchool($this->school, fn () => StaffQuery::sole());
        $this->actingAs($this->mathsTeacher)->get(route('appraisals.index'))->assertSee('Reply needed');
        $this->post(route('queries.respond', $query), ['response' => 'I was on sick leave.'])->assertRedirect();
        $this->actingAs($this->englishTeacher)->get(route('queries.show', $query))->assertOk()->assertSee('I was on sick leave.');
        $this->actingAs($this->principal)->post(route('queries.store'), ['staff_id' => $maths->id, 'kind' => 'commendation', 'subject' => 'Great inter-house sports', 'details' => 'Well done.'])->assertRedirect();
        $this->assertSame(2, $this->inSchool($this->school, fn () => StaffQuery::count()));
    }
}
