<?php

namespace Tests\Feature\GoLive;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Promotion;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Services\StandardStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermCloseTest extends TestCase
{
    use RefreshDatabase;

    private $school;

    private $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->schoolWithStructure();
        $this->principal = $this->schoolUser($this->school, 'principal');
    }

    /** A student in an arm of the named class, with a session average. */
    private function student(string $class, string $name, ?float $average): Student
    {
        return $this->inSchool($this->school, function () use ($class, $name, $average) {
            $arm = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', $class))->orderBy('name')->firstOrFail();
            $term = Term::current();
            $s = Student::create(['admission_no' => $name, 'first_name' => $name, 'last_name' => 'Test', 'gender' => 'female', 'status' => 'active']);
            $s->enrollIn($arm, $term->academicSession);
            if ($average !== null) {
                ResultSummary::create(['term_id' => $term->id, 'class_arm_id' => $arm->id, 'student_id' => $s->id, 'total' => $average, 'average' => $average, 'subjects_count' => 1]);
            }

            return $s;
        });
    }

    private function lastTermCurrent(): void
    {
        $this->inSchool($this->school, function () {
            Term::current()->academicSession->terms()->reorder('number', 'desc')->first()->makeCurrent();
        });
    }

    public function test_the_checklist_blocks_closing_until_results_are_published_unless_forced_with_a_reason(): void
    {
        $this->student('JSS 1', 'Ada', 60);
        $this->onSchool($this->school)->actingAs($this->principal);

        $this->get(route('session.index'))->assertOk()->assertSee('Classes with unpublished results')->assertSee('JSS 1 A');
        $first = $this->inSchool($this->school, fn () => Term::current());

        $this->post(route('session.close'))->assertSessionHas('error');
        $this->post(route('session.close'), ['force' => '1'])->assertSessionHas('error');
        $this->assertNull($this->inSchool($this->school, fn () => $first->fresh()->closed_at));

        $this->post(route('session.close'), ['force' => '1', 'reason' => 'Mid-term pilot'])->assertSessionHas('status');
        $this->inSchool($this->school, function () use ($first) {
            $this->assertNotNull($first->fresh()->closed_at);
            $this->assertSame(2, Term::current()->number);
        });
    }

    public function test_publishing_everything_lets_the_term_close_and_moves_to_the_next(): void
    {
        $this->student('JSS 1', 'Ada', 60);
        $this->inSchool($this->school, function () {
            $arm = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->orderBy('name')->first();
            ResultPublication::for(Term::current(), $arm)->update(['status' => 'published']);
        });
        $this->onSchool($this->school)->actingAs($this->principal)->post(route('session.close'))->assertSessionHas('status');
        $this->assertSame(2, $this->inSchool($this->school, fn () => Term::current()->number));
    }

    public function test_teachers_cannot_close_terms(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'class_teacher'))
            ->get(route('session.index'))->assertForbidden();
    }

    public function test_promotion_follows_the_pass_mark_with_overrides_and_graduates_the_final_class(): void
    {
        $pass = $this->student('JSS 1', 'Pass', 55);
        $fail = $this->student('JSS 1', 'Fail', 30);
        $saved = $this->student('JSS 1', 'Saved', 35);
        $leaver = $this->student('JSS 3', 'Leaver', 70);
        $this->inSchool($this->school, function () {
            SchoolClass::where('name', 'JSS 3')->update(['is_final' => true]);
            app(StandardStructure::class)->createSessionAndTerms(Term::current()->academicSession->starts_on->year + 1);
        });
        $this->onSchool($this->school)->actingAs($this->principal);

        // Not before the last term is closed.
        $this->get(route('session.promotion'))->assertOk()->assertSee('Close the last term');
        $this->post(route('session.promote'))->assertSessionHas('error');

        $this->lastTermCurrent();
        $this->post(route('session.close'), ['force' => '1', 'reason' => 'Test'])->assertSessionHas('status');
        $current = $this->inSchool($this->school, fn () => Term::current());
        $this->assertSame(3, $current->number, 'stays on the closed last term until the new session starts');

        $arm = $this->inSchool($this->school, fn () => ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->orderBy('name')->first());
        $this->get(route('session.promotion', ['arm' => $arm->ulid]))->assertOk()->assertSee('Repeat the class');

        // Starting the next session needs every student decided.
        $this->post(route('session.start'))->assertSessionHas('error');

        $this->post(route('session.promote'), ['arm' => $arm->ulid, 'decisions' => [$saved->ulid => 'promote']])->assertSessionHas('status');
        $this->post(route('session.promote'))->assertSessionHas('status');
        $this->post(route('session.promote'))->assertSessionHas('status', 'Nothing left to promote here.');

        $this->inSchool($this->school, function () use ($pass, $fail, $saved, $leaver) {
            $next = AcademicSession::orderByDesc('starts_on')->first();
            $class = fn (Student $s) => Enrollment::with('classArm.schoolClass')->where(['student_id' => $s->id, 'academic_session_id' => $next->id])->first()?->classArm->schoolClass->name;
            $this->assertSame('JSS 2', $class($pass));
            $this->assertSame('JSS 1', $class($fail));
            $this->assertSame('JSS 2', $class($saved));
            $this->assertNull($class($leaver));
            $this->assertSame('graduated', $leaver->fresh()->status);
            $this->assertTrue(Promotion::where('student_id', $saved->id)->value('overridden'));
            $this->assertSame(4, Promotion::count());
        });

        $this->post(route('session.start'))->assertRedirect(route('session.index'));
        $this->inSchool($this->school, function () {
            $this->assertSame(1, Term::current()->number);
            $this->assertSame(AcademicSession::orderByDesc('starts_on')->first()->id, Term::current()->academic_session_id);
        });
    }
}
