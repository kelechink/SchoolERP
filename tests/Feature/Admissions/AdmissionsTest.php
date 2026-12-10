<?php

namespace Tests\Feature\Admissions;

use App\Models\Application;
use App\Models\ClassArm;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdmissionsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private SchoolClass $jss1;

    private ClassArm $arm;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        Http::fake(['*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/form', 'reference' => 'x']]),
            '*' => Http::response(['status' => false, 'message' => 'not in tests'], 400)]);
        $this->school = $this->schoolWithStructure(['jss'], ['plan' => 'plus']);
        $this->admin = $this->schoolUser($this->school, 'admin_officer');
        $this->inSchool($this->school, function () {
            $this->jss1 = SchoolClass::where('name', 'JSS 1')->firstOrFail();
            $this->arm = $this->jss1->arms()->firstOrFail();
            $item = FeeItem::create(['name' => 'Tuition', 'category' => 'tuition']);
            FeeStructure::create(['term_id' => Term::current()->id, 'school_class_id' => $this->jss1->id, 'fee_item_id' => $item->id, 'amount_kobo' => 25_000_000]);
            $this->school->putSettings(['admissions' => ['form_fee_kobo' => 500_000, 'open' => true, 'intro' => 'Entrance test every Saturday.']]);
        });
    }

    private function webhook(string $reference, int $amount)
    {
        $payload = json_encode(['event' => 'charge.success', 'data' => ['id' => 1, 'status' => 'success', 'reference' => $reference, 'amount' => $amount, 'customer' => ['customer_code' => 'CUS_none']]]);
        $this->onPlatformSite();

        return $this->call('POST', '/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, config('services.paystack.secret')),
        ], $payload);
    }

    private function form(array $overrides = []): array
    {
        return array_replace([
            'first_name' => 'Zainab', 'last_name' => 'Musa', 'gender' => 'female', 'date_of_birth' => now()->subYears(11)->toDateString(),
            'school_class_id' => $this->jss1->id, 'previous_school' => 'Bright Stars Primary', 'parent_name' => 'Hauwa Musa',
            'parent_phone' => '0803 444 5555', 'relationship' => 'mother', 'consent' => '1',
            'documents' => [UploadedFile::fake()->create('birth-certificate.pdf', 200, 'application/pdf')],
        ], $overrides);
    }

    public function test_a_parent_applies_pays_the_form_fee_and_is_admitted(): void
    {
        // A sibling is already at the school with the same parent phone.
        $sibling = $this->inSchool($this->school, fn () => app(StudentRegistrar::class)->register(
            ['first_name' => 'Musa', 'last_name' => 'Musa', 'gender' => 'male'], $this->arm, [['name' => 'Hauwa Musa', 'phone' => '08034445555']]));

        $this->onSchool($this->school)->get(route('apply.create'))->assertOk()->assertSee('Entrance test every Saturday.')->assertSee('₦5,000.00');
        $this->post(route('apply.store'), $this->form(['consent' => null]))->assertSessionHasErrors('consent');
        $this->post(route('apply.store'), $this->form(['website' => 'spam']))->assertSessionHasErrors('website');
        $this->post(route('apply.store'), $this->form())->assertRedirect();

        $app = $this->inSchool($this->school, fn () => Application::sole());
        $this->assertSame(['pending_fee', '+2348034445555', 500_000], [$app->status, $app->parent_phone, $app->fee_kobo]);
        Storage::disk('local')->assertExists($app->documents[0]['path']);
        $this->inSchool($this->school, fn () => $this->assertStringContainsString('₦5,000.00', Message::where('kind', 'admissions')->sole()->body));

        // The tracking page needs the signed link.
        $this->get(route('apply.status', $app))->assertForbidden();
        $status = $this->inSchool($this->school, fn () => $app->trackingUrl());
        $this->get($status)->assertOk()->assertSee('APP/');

        // Pay online; Paystack's webhook confirms it.
        $pay = $this->inSchool($this->school, fn () => URL::signedRoute('apply.pay', ['application' => $app]));
        $this->post($pay)->assertRedirect('https://checkout.paystack.com/form');
        $reference = $app->fresh()->fee_reference;
        $this->webhook($reference, 500_000)->assertOk()->assertJson(['status' => 'ok']);
        $this->assertSame('new', $app->fresh()->status);

        // The admissions desk books an assessment, then offers a place.
        $this->onSchool($this->school)->actingAs($this->admin)->get(route('admissions.index'))->assertOk()->assertSee('Zainab Musa');
        $this->get(route('admissions.show', $app))->assertOk()->assertSee('Already has 1 child(ren) here');
        $this->get(route('admissions.document', [$app, 0]))->assertOk();
        $this->post(route('admissions.act', $app), ['action' => 'admit'])->assertSessionHasErrors('action'); // no offer yet
        $this->post(route('admissions.act', $app), ['action' => 'test', 'test_at' => now()->addDays(3)->format('Y-m-d\TH:i'), 'test_venue' => 'Library'])->assertSessionHas('status');
        $this->post(route('admissions.act', $app), ['action' => 'assess', 'test_score' => '72', 'assessment_notes' => 'Strong in maths'])->assertSessionHas('status');
        $this->post(route('admissions.act', $app), ['action' => 'offer', 'offer_class_arm_id' => $this->arm->id, 'offer_expires_on' => now()->addWeek()->toDateString()])->assertSessionHas('status');
        $this->assertSame('offered', $app->fresh()->status);

        // The parent reads the offer letter and accepts.
        auth()->logout();
        $letter = $this->inSchool($this->school, fn () => URL::signedRoute('apply.offer', ['application' => $app]));
        $this->get($letter)->assertOk()->assertHeader('content-type', 'application/pdf');
        $accept = $this->inSchool($this->school, fn () => URL::signedRoute('apply.accept', ['application' => $app]));
        $this->post($accept)->assertRedirect();
        $this->assertNotNull($app->fresh()->accepted_at);

        // Admit: one student, the same parent record as the sibling, this term's invoice, and a welcome message.
        $this->actingAs($this->admin)->post(route('admissions.act', $app), ['action' => 'admit'])->assertRedirect();
        $this->inSchool($this->school, function () use ($app, $sibling) {
            $student = Student::where('first_name', 'Zainab')->sole();
            $this->assertSame($student->id, $app->fresh()->student_id);
            $this->assertSame('admitted', $app->fresh()->status);
            $this->assertSame(1, Guardian::count());
            $this->assertTrue($student->guardians->first()->is($sibling->guardians->first()));
            $this->assertSame(25_000_000, Invoice::where('student_id', $student->id)->sole()->lines->sum('amount_kobo'));
            $this->assertStringContainsString($student->admission_no, Message::where('kind', 'admissions')->latest('id')->first()->body);
            $this->assertSame($this->arm->id, $student->currentEnrollment()?->class_arm_id ?? $student->enrollments()->first()->class_arm_id);
        });
    }

    public function test_cash_fee_rejection_and_closed_form(): void
    {
        $this->onSchool($this->school)->post(route('apply.store'), $this->form(['documents' => []]))->assertRedirect();
        $app = $this->inSchool($this->school, fn () => Application::sole());
        $this->actingAs($this->admin)->post(route('admissions.act', $app), ['action' => 'offer', 'offer_class_arm_id' => $this->arm->id])->assertSessionHasErrors('action'); // fee first
        $this->post(route('admissions.act', $app), ['action' => 'fee', 'fee_method' => 'cash'])->assertSessionHas('status');
        $this->post(route('admissions.act', $app), ['action' => 'reject', 'decision_note' => 'Class is full'])->assertSessionHas('status');
        $this->assertSame('rejected', $app->fresh()->status);
        $this->post(route('admissions.act', $app), ['action' => 'offer', 'offer_class_arm_id' => $this->arm->id])->assertSessionHasErrors('action'); // closed

        // Teachers cannot see applications.
        $this->actingAs($this->schoolUser($this->school, 'class_teacher'))->get(route('admissions.index'))->assertForbidden();

        $this->actingAs($this->admin)->put(route('admissions.settings'), ['form_fee' => '0', 'open' => '0'])->assertSessionHas('status');
        auth()->logout();
        $this->get(route('apply.create'))->assertOk()->assertSee('Applications are closed');
        $this->post(route('apply.store'), $this->form(['documents' => []]))->assertForbidden();
    }
}
