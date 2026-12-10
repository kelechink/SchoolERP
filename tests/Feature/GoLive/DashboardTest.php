<?php

namespace Tests\Feature\GoLive;

use App\Models\AttendanceRecord;
use App\Models\Student;
use App\Services\Dashboard\Analytics;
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

    public function test_trends_compare_with_the_previous_period_and_the_range_can_change(): void
    {
        $this->inSchool($this->school, function () {
            app(InvoiceGenerator::class)->generate($this->term);
            app(PaymentRecorder::class)->confirmOnline('DASH-NOW', 3_000_000, [], $this->student, 'dedicated_account');
            $this->travel(-10)->days();
            app(PaymentRecorder::class)->confirmOnline('DASH-OLD', 1_000_000, [], $this->student, 'dedicated_account');
            $this->travel(-30)->days();
            app(PaymentRecorder::class)->confirmOnline('DASH-OLDER', 2_000_000, [], $this->student, 'dedicated_account');
            $this->travelBack();
        });
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());

        $analytics = app(Analytics::class);
        [$week, $month] = $this->inSchool($this->school, fn () => [
            $analytics->collections($analytics->range('7d', $this->term)),
            $analytics->collections($analytics->range('30d', $this->term)),
        ]);
        $this->assertSame([3_000_000, 1_000_000, 200.0], [$week['total'], $week['previous'], $week['change']]); // 10 days ago is in the 7 days before
        $this->assertCount(7, $week['series']);
        $this->assertSame([4_000_000, 2_000_000, 100.0], [$month['total'], $month['previous'], $month['change']]);
        $this->assertSame(3_000_000, end($week['series'])['value']);

        $proprietor = $this->schoolUser($this->school, 'proprietor');
        $this->onSchool($this->school)->actingAs($proprietor)->get(route('dashboard', ['range' => '7d']))->assertOk()
            ->assertSee('Money received')->assertSee('Received · last 7 days')->assertSee('+200%')->assertSee('vs previous 7 days')
            ->assertSee('Fees by class')->assertSee('Week ', false);
        $current = fn ($html) => preg_match('/aria-current="true"\s*>\s*([^<]+)</', $html, $m) ? trim($m[1]) : null;
        $this->assertSame('Last 7 days', $current($this->get(route('dashboard', ['range' => '7d']))->getContent()));
        $this->assertSame('Last 30 days', $current($this->get(route('dashboard', ['range' => 'nonsense']))->getContent()));

        // Teachers see neither money charts nor the period switch.
        $this->actingAs($this->schoolUser($this->school, 'subject_teacher'))->get(route('dashboard'))->assertOk()
            ->assertDontSee('Money received')->assertDontSee('Fees by class')->assertDontSee('aria-label="Period"', false);
    }
}
