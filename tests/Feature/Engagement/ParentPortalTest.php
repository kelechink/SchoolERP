<?php

namespace Tests\Feature\Engagement;

use App\Models\ClassArm;
use App\Models\Invoice;
use App\Models\LoginCode;
use App\Models\Message;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ParentPortalTest extends TestCase
{
    use RefreshDatabase;

    private $school;

    private Student $ada;

    private Student $other;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());
        $this->school = $this->schoolWithStructure();
        $this->inSchool($this->school, function () {
            $reg = app(StudentRegistrar::class);
            $this->ada = $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], ClassArm::first(), [['name' => 'Mrs Obi', 'phone' => '08031111111']]);
            $this->other = $reg->register(['first_name' => 'Kemi', 'last_name' => 'Ade', 'gender' => 'female'], ClassArm::first(), [['name' => 'Mr Ade', 'phone' => '08032222222']]);
        });
    }

    private function lastCode(): string
    {
        $body = $this->inSchool($this->school, fn () => Message::where('kind', 'otp')->latest('id')->value('body'));
        preg_match('/\d{6}/', $body, $m);

        return $m[0];
    }

    private function signIn(): void
    {
        $this->onSchool($this->school);
        $this->post(route('portal.login.send'), ['phone' => '0803 111 1111'])->assertRedirect(route('portal.verify'));
        $this->post(route('portal.verify.check'), ['code' => $this->lastCode()])->assertRedirect(route('portal.home'));
    }

    public function test_parent_signs_in_with_a_code_and_sees_only_their_child(): void
    {
        $this->signIn();
        $this->assertAuthenticated();
        $user = auth()->user();
        $this->assertTrue($user->hasRole('parent'));

        $this->get(route('portal.home'))->assertOk()->assertSee('Ada')->assertDontSee('Kemi');
        $this->get(route('portal.child', $this->ada))->assertOk();
        $this->get(route('portal.child', $this->other))->assertNotFound();

        // Staff pages are closed to parents; the dashboard sends them to the portal.
        $this->get(route('dashboard'))->assertRedirect(route('portal.home'));
        $this->get(route('students.index'))->assertForbidden();
    }

    public function test_unknown_numbers_get_the_same_answer_and_no_code(): void
    {
        $this->onSchool($this->school);
        $this->post(route('portal.login.send'), ['phone' => '08039999999'])
            ->assertRedirect(route('portal.verify'))->assertSessionHas('status');
        $this->assertSame(0, $this->inSchool($this->school, fn () => LoginCode::count() + Message::count()));
        $this->post(route('portal.verify.check'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_codes_lock_after_five_wrong_tries(): void
    {
        $this->onSchool($this->school);
        $this->post(route('portal.login.send'), ['phone' => '08031111111']);
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $i) {
            $this->post(route('portal.verify.check'), ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post(route('portal.verify.check'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_at_most_three_codes_per_quarter_hour(): void
    {
        $this->onSchool($this->school);
        foreach (range(1, 4) as $i) {
            $this->post(route('portal.login.send'), ['phone' => '08031111111']);
        }
        $this->assertSame(3, $this->inSchool($this->school, fn () => LoginCode::count()));
    }

    public function test_owing_parents_see_results_according_to_the_clearance_rule(): void
    {
        $this->inSchool($this->school, function () {
            $term = Term::current();
            $arm = ClassArm::first();
            ResultSummary::create(['term_id' => $term->id, 'class_arm_id' => $arm->id, 'student_id' => $this->ada->id, 'total' => 150, 'average' => 75, 'subjects_count' => 2, 'position' => 1, 'out_of' => 2, 'verify_code' => 'ABCD1234']);
            ResultPublication::for($term, $arm)->update(['status' => 'published', 'published_at' => now()]);
            $invoice = Invoice::create(['student_id' => $this->ada->id, 'term_id' => $term->id, 'number' => 'INV/1', 'status' => 'open']);
            $invoice->lines()->create(['description' => 'Tuition', 'amount_kobo' => 1_000_000]);
            $this->school->putSettings(['fee_clearance_rule' => 'none']);
        });
        $term = $this->inSchool($this->school, fn () => Term::current());

        $this->signIn();
        $this->get(route('portal.result', [$this->ada, $term]))->assertForbidden();
        $this->get(route('portal.report-card', [$this->ada, $term]))->assertForbidden();

        $this->inSchool($this->school, fn () => $this->school->putSettings(['fee_clearance_rule' => 'partial']));
        $this->get(route('portal.result', [$this->ada, $term]))->assertOk()->assertSee('75');
        $this->get(route('portal.report-card', [$this->ada, $term]))->assertForbidden();

        $this->inSchool($this->school, fn () => Invoice::query()->update(['status' => 'paid']));
        $this->get(route('portal.report-card', [$this->ada, $term]))->assertOk();
    }

    public function test_inactive_parent_accounts_cannot_sign_in(): void
    {
        $this->signIn();
        $user = auth()->user();
        auth()->logout();
        $this->inSchool($this->school, fn () => User::whereKey($user->id)->update(['is_active' => false]));

        $this->post(route('portal.login.send'), ['phone' => '08031111111']);
        $this->post(route('portal.verify.check'), ['code' => $this->lastCode()])->assertSessionHasErrors('code');
        $this->assertGuest();
    }
}
