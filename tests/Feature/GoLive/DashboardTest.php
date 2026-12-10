<?php

namespace Tests\Feature\GoLive;

use App\Models\AttendanceRecord;
use App\Models\Student;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Fees\FeesFixture;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use FeesFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());
        $this->buildFees();
    }

    public function test_the_proprietor_sees_collection_attendance_and_enrolment(): void
    {
        $this->inSchool($this->school, function () {
            $other = Student::create(['admission_no' => 'F2', 'first_name' => 'Tobi', 'last_name' => 'Owes', 'gender' => 'male', 'status' => 'active']);
            $other->enrollIn($this->arm, $this->term->academicSession);
            app(InvoiceGenerator::class)->generate($this->term);
            app(PaymentRecorder::class)->confirmOnline('DASH-1', 2_500_000, [], $this->student, 'dedicated_account');
            AttendanceRecord::create(['student_id' => $this->student->id, 'class_arm_id' => $this->arm->id, 'term_id' => $this->term->id, 'date' => today(), 'status' => 'present']);
            AttendanceRecord::create(['student_id' => $other->id, 'class_arm_id' => $this->arm->id, 'term_id' => $this->term->id, 'date' => today(), 'status' => 'absent']);
        });

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'))
            ->get(route('dashboard'))->assertOk()
            ->assertSee('Collected this term')->assertSee('₦25,000.00')
            ->assertSee('Payments today')->assertSee('1 payment')
            ->assertSee('Attendance today')->assertSee('50%')
            ->assertSee('Top debtors')->assertSee('Enrolment by class')
            ->assertSee('Getting started');
    }

    public function test_a_teacher_does_not_see_school_money(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'subject_teacher'))
            ->get(route('dashboard'))->assertOk()
            ->assertDontSee('Collected this term')->assertDontSee('Top debtors')->assertDontSee('Getting started');
    }
}
