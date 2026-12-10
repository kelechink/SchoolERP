<?php

namespace Tests\Feature\GoLive;

use App\Models\Activity;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Message;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\SchoolContract;
use App\Models\Student;
use App\Services\ModuleCatalogue;
use App\Services\Platform\PlatformBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->school = $this->createSchool(['plan' => 'plus']);
        $this->inSchool($this->school, function () {
            foreach (range(1, 10) as $i) {
                Student::create(['admission_no' => 'S'.$i, 'first_name' => 'S'.$i, 'last_name' => 'Test', 'gender' => 'male', 'status' => 'active']);
            }
        });
    }

    private function catalogue(array $overrides = []): array
    {
        return array_replace_recursive([
            'plans' => ['essentials' => ['name' => 'Essentials', 'price_naira' => 1000], 'plus' => ['name' => 'Plus', 'price_naira' => 1800], 'complete' => ['name' => 'Complete', 'price_naira' => 2000]],
            'modules' => collect(config('figureedu.modules'))->map(fn ($m) => $m['plan'])->all(),
            'founding_discount_percent' => 25,
            'bus_per_term_naira' => 20000,
            'allowances' => ['essentials' => ['sms' => 2, 'whatsapp' => 6, 'ai' => 0], 'plus' => ['sms' => 1, 'whatsapp' => 1, 'ai' => 1], 'complete' => ['sms' => 4, 'whatsapp' => 15, 'ai' => 8]],
            'unit_costs' => ['sms' => 5, 'whatsapp' => 10, 'ai_per_1k_tokens' => 20],
        ], $overrides);
    }

    public function test_catalogue_changes_prices_modules_and_discount(): void
    {
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->get(route('admin.catalogue.edit'))->assertOk()->assertSee('Module switches');

        // Move CBT from Plus to Complete, and apply to existing schools.
        $this->put(route('admin.catalogue.update'), $this->catalogue(['modules' => ['cbt' => 'complete'], 'apply_modules' => '1']))
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Modules updated for 1 school'));

        $this->assertSame(180_000, (int) config('figureedu.plans.plus.price_per_student_kobo'));
        $this->assertSame(25, (int) config('figureedu.billing.founding_discount_percent'));
        $this->assertNotContains('cbt', ModuleCatalogue::forPlan('plus'));
        $this->assertFalse($this->school->fresh()->hasModule('cbt'));

        // Billing reads the new price.
        app(PlatformBilling::class)->generate('First Term');
        $this->assertSame(10 * 180_000, PlatformInvoice::sole()->amount_kobo);

        // Core modules cannot be add-ons.
        $this->put(route('admin.catalogue.update'), $this->catalogue(['modules' => ['fees' => 'addon']]))->assertStatus(422);

        // School staff never reach the back office.
        $this->actingAs($this->schoolUser($this->school, 'proprietor'))->get(route('admin.catalogue.edit'))->assertForbidden();
    }

    public function test_usage_counts_messages_and_ai_against_allowance(): void
    {
        $this->inSchool($this->school, function () {
            $base = ['to' => '2348000000000', 'kind' => 'broadcast', 'body' => 'Hi', 'status' => 'sent', 'sent_at' => now()];
            foreach (range(1, 12) as $i) {
                Message::create($base + ['channel' => 'sms']);
            }
            Message::create($base + ['channel' => 'whatsapp', 'sender' => 'shared']);
            Message::create($base + ['channel' => 'whatsapp', 'sender' => 'own']);
            Message::create(['status' => 'failed', 'channel' => 'sms'] + $base);
            $conversation = AiConversation::create(['channel' => 'portal', 'phone' => '2348000000000']);
            AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'assistant', 'channel' => 'portal', 'body' => 'Hello', 'meta' => ['usage' => ['input' => 1500, 'output' => 500]]]);
        });
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->put(route('admin.catalogue.update'), $this->catalogue());

        $response = $this->get(route('admin.usage.index'))->assertOk();
        $row = collect($response->viewData('rows'))->firstWhere('school.id', $this->school->id);
        $this->assertSame(['used' => 12, 'allowance' => 10], $row['sms']);
        $this->assertSame(['used' => 1, 'own' => 1, 'allowance' => 10], $row['whatsapp']);
        $this->assertSame(1, $row['ai']['used']);
        $this->assertSame(2000, $row['ai']['tokens']);
        // 12 SMS × ₦5 + 1 shared WhatsApp × ₦10 + 2k tokens × ₦20 = ₦110 (own-number WhatsApp is not costed).
        $this->assertSame(11_000, $row['cost_kobo']);
        $this->assertSame(intdiv(10 * 180_000, 4), $row['revenue_kobo']);
    }

    public function test_contracts_are_stored_listed_and_removed(): void
    {
        Storage::fake('local');
        $admin = $this->platformAdmin();
        $this->onAdminHost()->actingAs($admin);

        $this->post(route('admin.contracts.store', $this->school), [
            'kind' => 'service_agreement', 'signed_on' => today()->subYear()->addDays(20)->toDateString(), 'renews_on' => today()->addDays(20)->toDateString(),
            'file' => UploadedFile::fake()->create('agreement.pdf', 200, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $contract = SchoolContract::sole();
        Storage::disk('local')->assertExists($contract->path);
        $this->assertSame('due', $contract->renewalState());

        $this->get(route('admin.contracts.index'))->assertOk()->assertSee('Renewals due')->assertSee($this->school->name)->assertSee('Data processing agreement');
        $this->get(route('admin.schools.show', $this->school))->assertOk()->assertSee('Service agreement');
        $this->get(route('admin.contracts.download', [$this->school, $contract]))->assertOk()->assertDownload('agreement.pdf');

        // A contract is only reachable through its own school.
        $other = $this->createSchool();
        $this->get(route('admin.contracts.download', [$other, $contract]))->assertNotFound();

        $this->delete(route('admin.contracts.destroy', [$this->school, $contract]))->assertRedirect();
        $this->assertSame(0, SchoolContract::count());
        Storage::disk('local')->assertMissing($contract->path);
    }

    public function test_every_back_office_change_is_in_the_platform_audit_log(): void
    {
        $admin = $this->platformAdmin();
        $this->onAdminHost()->actingAs($admin);

        $this->put(route('admin.schools.update', $this->school), [
            'name' => $this->school->name, 'slug' => $this->school->slug, 'plan' => 'plus', 'status' => 'active',
            'primary_colour' => '#1e3a8a', 'secondary_colour' => '#f59e0b', 'setup_fee_status' => 'paid', 'is_founding' => '0',
            'account_manager_id' => $admin->id, 'modules' => ModuleCatalogue::forPlan('plus'),
        ])->assertRedirect();
        $this->assertSame($admin->id, $this->school->fresh()->account_manager_id);

        $entry = Activity::where('event', 'admin')->latest('id')->first();
        $this->assertSame($admin->id, $entry->causer_id);
        $this->assertSame($this->school->id, $entry->school_id);
        $this->assertSame('admin.schools.update', $entry->properties['route']);
        $this->assertContains('setup_fee_status', $entry->properties['fields']);

        $this->get(route('admin.audit.index'))->assertOk()->assertSee('Schools update')->assertSee($this->school->name);
        $this->get(route('admin.schools.index'))->assertOk()->assertSee($admin->name)->assertSee('Students');
    }
}
