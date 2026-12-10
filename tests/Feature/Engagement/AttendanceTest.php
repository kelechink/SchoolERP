<?php

namespace Tests\Feature\Engagement;

use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\Message;
use App\Models\Staff;
use App\Models\Student;
use App\Models\SyncReceipt;
use App\Models\Term;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private $school;

    private ClassArm $arm;

    private Student $ada;

    private Student $bayo;

    private $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(8, 30)->utc()); // school morning
        $this->school = $this->schoolWithStructure();
        $this->teacher = $this->schoolUser($this->school, 'class_teacher');

        $this->inSchool($this->school, function () {
            $term = Term::current();
            $term->update(['starts_on' => today()->subMonth(), 'ends_on' => today()->addMonth()]);
            $this->arm = ClassArm::first();
            $staff = Staff::create(['staff_no' => 'T', 'first_name' => 'Class', 'last_name' => 'Teacher']);
            $staff->user()->associate($this->teacher)->save();
            $this->arm->update(['class_teacher_id' => $staff->id]);
            $reg = app(StudentRegistrar::class);
            $this->ada = $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $this->arm, [['name' => 'Mrs Obi', 'phone' => '08031111111']]);
            $this->bayo = $reg->register(['first_name' => 'Bayo', 'last_name' => 'Ade', 'gender' => 'male'], $this->arm, [['name' => 'Mr Ade', 'phone' => '08032222222']]);
        });
    }

    public function test_class_teacher_takes_the_register_and_parents_of_absent_children_are_alerted_once(): void
    {
        $this->onSchool($this->school)->actingAs($this->teacher);
        $this->get(route('attendance.index'))->assertOk()->assertSee('Take register');
        $this->get(route('attendance.show', $this->arm))->assertOk()->assertSee('Obi, Ada');

        $marks = ['date' => today()->toDateString(), 'marks' => [$this->ada->ulid => 'present', $this->bayo->ulid => 'absent']];
        $this->post(route('attendance.store', $this->arm), $marks)->assertSessionHas('status');
        $this->post(route('attendance.store', $this->arm), $marks)->assertSessionHas('status'); // saved again: no second alert

        $this->inSchool($this->school, function () {
            $this->assertSame(2, AttendanceRecord::count());
            $alert = Message::sole();
            $this->assertSame('absence', $alert->kind);
            $this->assertSame('+2348032222222', $alert->to);
            $this->assertStringContainsString('Bayo Ade was marked absent', $alert->body);
        });
    }

    public function test_other_teachers_cannot_take_this_register(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'class_teacher'))
            ->get(route('attendance.show', $this->arm))->assertForbidden();
    }

    public function test_future_dates_are_refused(): void
    {
        $this->onSchool($this->school)->actingAs($this->teacher)
            ->post(route('attendance.store', $this->arm), ['date' => today()->addDay()->toDateString(), 'marks' => [$this->ada->ulid => 'present']])
            ->assertSessionHas('error');
    }

    public function test_offline_registers_sync_once(): void
    {
        $this->onSchool($this->school)->actingAs($this->teacher);
        $change = ['client_id' => 'reg-1', 'arm' => $this->arm->ulid, 'date' => today()->toDateString(), 'marks' => [$this->ada->ulid => 'late']];

        $this->postJson(route('attendance.sync'), ['changes' => [$change]])->assertJsonPath('results.0.outcome', 'applied');
        $this->postJson(route('attendance.sync'), ['changes' => [$change]])->assertJsonPath('results.0.duplicate', true);

        $this->inSchool($this->school, function () {
            $this->assertSame('late', AttendanceRecord::sole()->status);
            $this->assertSame(1, SyncReceipt::count());
        });
    }

    public function test_absence_alerts_can_be_switched_off(): void
    {
        $this->inSchool($this->school, fn () => $this->school->putSettings(['absence_alerts' => false]));
        $this->onSchool($this->school)->actingAs($this->teacher)
            ->post(route('attendance.store', $this->arm), ['date' => today()->toDateString(), 'marks' => [$this->bayo->ulid => 'absent']]);

        $this->assertSame(0, $this->inSchool($this->school, fn () => Message::count()));
    }
}
