<?php

namespace Tests\Feature\GoLive;

use App\Models\CampusTransfer;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\School;
use App\Models\SchoolGroup;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Platform\PlatformBilling;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MultiCampusTest extends TestCase
{
    use RefreshDatabase;

    private School $lekki;

    private School $ajah;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $group = SchoolGroup::create(['name' => 'Greenfield Schools']);
        $this->lekki = $this->schoolWithStructure(['jss'], ['slug' => 'greenfield-lekki', 'school_group_id' => $group->id, 'campus_name' => 'Lekki campus']);
        $this->ajah = $this->schoolWithStructure(['jss'], ['slug' => 'greenfield-ajah', 'school_group_id' => $group->id, 'campus_name' => 'Ajah campus']);
        $this->owner = $this->schoolUser($this->lekki, 'proprietor', ['email' => 'owner@greenfield.test']);
    }

    private function linkOwner(): void
    {
        $this->onAdminHost()->actingAs($this->platformAdmin())
            ->post(route('admin.schools.link-owner', $this->lekki))
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '1 linked'));
        Auth::logout();
    }

    private function ajahAccount(): User
    {
        return User::withoutGlobalScope(SchoolScope::class)->where(['school_id' => $this->ajah->id, 'email' => 'owner@greenfield.test'])->firstOrFail();
    }

    public function test_owner_is_linked_and_hops_between_campuses_with_a_one_time_token(): void
    {
        $this->linkOwner();
        $ajahOwner = $this->ajahAccount();
        $this->assertSame($this->owner->fresh()->group_person, $ajahOwner->group_person);
        $this->assertSame($this->owner->fresh()->password, $ajahOwner->password, 'same password on every campus');
        $this->assertTrue($this->inSchool($this->ajah, fn () => $ajahOwner->hasRole('proprietor')));

        // Sidebar offers the switch and the overview.
        $this->onSchool($this->lekki)->actingAs($this->owner->fresh());
        $this->get(route('dashboard'))->assertOk()->assertSee('Ajah campus')->assertSee('All campuses');

        $response = $this->post(route('campus.switch', 'greenfield-ajah'));
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('http://greenfield-ajah.'.config('figureedu.domain').'/campus/enter/', $location);

        // Arrive at the other campus (sessions are per host, so a fresh one): signed in there as the linked account.
        Auth::logout();
        $this->onSchool($this->ajah);
        $this->get($location)->assertRedirect(route('dashboard'));
        $this->assertSame($ajahOwner->id, Auth::id());
        $this->get(route('dashboard'))->assertOk();

        // The token works once only.
        Auth::logout();
        $this->get($location)->assertForbidden();
        $this->assertGuest();
    }

    public function test_only_linked_people_switch_or_see_the_group_overview(): void
    {
        $this->linkOwner();
        $principal = $this->schoolUser($this->lekki, 'principal');
        $this->onSchool($this->lekki)->actingAs($principal);
        $this->post(route('campus.switch', 'greenfield-ajah'))->assertNotFound();
        $this->get(route('campus.dashboard'))->assertNotFound();

        // A school outside the group cannot be reached even by the owner.
        $other = $this->createSchool(['slug' => 'elsewhere']);
        $this->schoolUser($other, 'proprietor', ['email' => 'owner@greenfield.test', 'group_person' => $this->owner->fresh()->group_person]);
        $this->actingAs($this->owner->fresh());
        $this->post(route('campus.switch', 'elsewhere'))->assertNotFound();

        // A hop token for Ajah cannot be spent on another campus's host.
        $location = $this->post(route('campus.switch', 'greenfield-ajah'))->headers->get('Location');
        Auth::logout();
        $this->onSchool($other)->get('http://elsewhere.'.config('figureedu.domain').'/campus/enter/'.basename($location))->assertForbidden();
    }

    public function test_group_overview_shows_each_campus_and_totals(): void
    {
        $this->linkOwner();
        foreach ([[$this->lekki, 3], [$this->ajah, 2]] as [$school, $n]) {
            $this->inSchool($school, function () use ($n) {
                foreach (range(1, $n) as $i) {
                    Student::create(['admission_no' => 'G'.$i, 'first_name' => 'S'.$i, 'last_name' => 'Test', 'gender' => 'male', 'status' => 'active']);
                }
            });
        }

        $this->onSchool($this->lekki)->actingAs($this->owner->fresh());
        $this->get(route('campus.dashboard'))->assertOk()
            ->assertSee('Greenfield Schools')->assertSee('Lekki campus')->assertSee('Ajah campus')
            ->assertViewHas('figures', fn ($f) => $f['totals']['students'] === 5 && count($f['rows']) === 2);
    }

    public function test_transfer_keeps_history_and_carries_details_parents_and_balance(): void
    {
        $student = $this->inSchool($this->lekki, function () {
            $term = Term::current();
            $arm = ClassArm::firstOrFail();
            $s = Student::create(['admission_no' => 'L1', 'first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female', 'status' => 'active', 'date_of_birth' => '2014-03-01']);
            $s->enrollIn($arm, $term->academicSession);
            $s->attachGuardian(Guardian::create(['name' => 'Mrs Obi', 'phone' => '08031234567']), 'mother', true);
            $invoice = Invoice::create(['student_id' => $s->id, 'term_id' => $term->id, 'number' => 'INV/L/1', 'status' => 'open']);
            InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Tuition', 'amount_kobo' => 5_000_000, 'paid_kobo' => 2_000_000]);

            return $s;
        });
        $ajahArm = $this->inSchool($this->ajah, fn () => ClassArm::firstOrFail());

        $bursar = $this->schoolUser($this->lekki, 'proprietor');
        $this->onSchool($this->lekki)->actingAs($bursar);
        $this->get(route('students.show', $student))->assertOk()->assertSee('Move to another campus');
        $this->getJson(route('campus.arms', 'greenfield-ajah'))->assertOk()->assertJsonFragment(['ulid' => $ajahArm->ulid]);

        $this->post(route('students.transfer', $student), ['campus' => 'greenfield-ajah', 'arm' => $ajahArm->ulid, 'reason' => 'Family moved'])
            ->assertRedirect(route('students.show', $student))
            ->assertSessionHas('status', fn ($s) => str_contains($s, '₦30,000'));

        $old = $student->fresh();
        $this->assertSame('transferred', $old->status);
        $this->assertStringContainsString('Ajah campus', $old->left_reason);

        $transfer = CampusTransfer::sole();
        $this->assertSame(3_000_000, $transfer->balance_kobo);
        $copy = $this->inSchool($this->ajah, fn () => Student::with('guardians', 'currentEnrollment')->findOrFail($transfer->to_student_id));
        $this->assertSame($this->ajah->id, $copy->school_id);
        $this->assertSame(['Ada', 'Obi', 'active', '2014-03-01'], [$copy->first_name, $copy->last_name, $copy->status, $copy->date_of_birth->toDateString()]);
        $this->assertSame($ajahArm->id, $copy->currentEnrollment->class_arm_id);
        $this->assertSame('Mrs Obi', $copy->guardians->sole()->name);
        $this->assertSame($this->ajah->id, $copy->guardians->sole()->school_id);
        $this->assertNotSame($student->guardians()->first()->id, $copy->guardians->sole()->id, 'parents are copied, not shared across tenants');

        // History on both sides; the source can no longer be reinstated or re-transferred.
        $this->get(route('students.show', $student))->assertOk()->assertSee('Moved to')->assertDontSee('Reinstate')->assertDontSee('Move to another campus');
        $this->post(route('students.transfer', $student), ['campus' => 'greenfield-ajah', 'arm' => $ajahArm->ulid])->assertStatus(422);
        $ajahUser = $this->schoolUser($this->ajah, 'proprietor');
        $this->onSchool($this->ajah)->actingAs($ajahUser)->get(route('students.show', $copy))->assertOk()->assertSee('Joined from')->assertSee('Lekki campus');
    }

    public function test_transfer_refuses_campuses_outside_the_group(): void
    {
        $other = $this->schoolWithStructure(['jss'], ['slug' => 'elsewhere']);
        $student = $this->inSchool($this->lekki, fn () => Student::create(['admission_no' => 'L2', 'first_name' => 'B', 'last_name' => 'C', 'gender' => 'male', 'status' => 'active']));
        $arm = $this->inSchool($other, fn () => ClassArm::firstOrFail());

        $this->onSchool($this->lekki)->actingAs($this->schoolUser($this->lekki, 'proprietor'));
        $this->post(route('students.transfer', $student), ['campus' => 'elsewhere', 'arm' => $arm->ulid])->assertStatus(422);
        $this->getJson(route('campus.arms', 'elsewhere'))->assertNotFound();
        $this->assertSame('active', $student->fresh()->status);
        $this->assertSame(0, CampusTransfer::count());
    }

    public function test_each_campus_is_billed_on_the_combined_count(): void
    {
        config(['figureedu.billing.group_discount_tiers' => [5 => 10]]);
        foreach ([[$this->lekki, 3], [$this->ajah, 2]] as [$school, $n]) {
            $this->inSchool($school, function () use ($n) {
                foreach (range(1, $n) as $i) {
                    Student::create(['admission_no' => 'B'.$i, 'first_name' => 'S'.$i, 'last_name' => 'Test', 'gender' => 'male', 'status' => 'active']);
                }
            });
        }

        $billing = app(PlatformBilling::class);
        $quote = $billing->quote($this->lekki->fresh());
        $this->assertSame(3, $quote['student_count']);
        $this->assertSame(5, $quote['group_student_count']);
        $this->assertSame(intdiv(3 * $quote['price_per_student_kobo'], 10), $quote['discount_kobo']);

        $single = $this->createSchool();
        $this->assertNull($billing->quote($single)['group_student_count']);
        $this->assertSame(0, $billing->quote($single)['discount_kobo']);
    }
}
