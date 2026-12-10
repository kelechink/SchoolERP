<?php

namespace Database\Seeders;

use App\Models\AiAssistant;
use App\Models\AiConversation;
use App\Models\Guardian;
use App\Models\KnowledgeItem;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Assistant\KnowledgeBase;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Assistant\MorningRun;
use App\Services\Assistant\SchoolAssistant;
use App\Services\Insights\WeeklyInsights;
use App\Services\Platform\PlatformBilling;
use App\Services\SchoolProvisioner;
use App\Services\Support\SupportDesk;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tours;
use Illuminate\Database\Seeder;

/**
 * Local demo data. Every seeded password is "password123" — never run this
 * against production.
 */
class DatabaseSeeder extends Seeder
{
    /** Milestone 6: a paid FigureEdu invoice, a support thread and a visit for the demo school. */
    private function goLiveDemo(School $school, CurrentSchool $current): void
    {
        $billing = app(PlatformBilling::class);
        $billing->generate('2026/2027 First Term', today()->subDays(60));
        $billing->markPaid(PlatformInvoice::sole(), 'TRF-DEMO-0001');

        $current->run($school, function () {
            $bursar = User::where('email', 'bursar@demo.test')->first();
            $desk = app(SupportDesk::class);
            $ticket = $desk->open($bursar, ['subject' => 'How do I record a bank deposit teller?', 'category' => 'training', 'priority' => 'normal',
                'body' => 'A parent paid at the bank and brought the teller. Where do I enter it?']);
            $ticket->forceFill(['created_at' => now()->subDays(3)])->save();
            $desk->post($ticket, null, 'Fees, Payments, Record payment: choose "Bank deposit" and attach a photo of the teller. Amounts from ₦50,000 need a second person to approve.', true);
            $desk->resolve($ticket);

            SiteVisit::create(['visited_on' => today()->subDays(12), 'visitor' => 'Tola Bakare (Figuraid)',
                'work_done' => "Trained 8 teachers on the score grid and offline mode.\nReviewed fee collection with the proprietor (74% collected).",
                'follow_ups' => 'Import the remaining 12 transfer students; set up the Paystack subaccount.']);
        });
    }

    /**
     * Milestone 7: the assistant switched on (portal chat only, no WhatsApp
     * number), a few knowledge items, two parent chats and a morning summary.
     * Uses the built-in offline model so seeding never calls the Claude API.
     */
    private function assistantDemo(School $school, CurrentSchool $current): void
    {
        app()->instance(AssistantModel::class, new OfflineModel);

        $current->run($school, function () {
            AiAssistant::forSchool(app(CurrentSchool::class)->get())->update(['enabled' => true, 'name' => 'Ada']);
            $principal = User::where('email', 'principal@demo.test')->first();
            foreach ([
                ['policies', 'School uniform', 'Monday to Thursday: green and white uniform with the school tie. Friday: house T-shirt and black trousers or skirt. Sandals are not allowed.'],
                ['policies', 'Lateness', 'Gates close at 7:45am. Pupils who arrive after 7:45am sign the late book; three lates in a term means a note to parents.'],
                ['transport', 'School bus', 'The school bus serves Gwarinpa, Kubwa and Jabi. Pick-up starts at 6:30am. Ask the admin office for the route list and fees.'],
                ['events', 'Inter-house sports', 'Inter-house sports holds on the last Saturday before mid-term break at the school field, from 9am. Parents are welcome.'],
            ] as [$category, $title, $body]) {
                $item = KnowledgeItem::create(['category' => $category, 'title' => $title, 'body' => $body, 'status' => 'published',
                    'source' => 'manual', 'owner_id' => $principal?->id, 'reviewed_on' => today()]);
                app(KnowledgeBase::class)->indexItem($item);
            }
            app(KnowledgeBase::class)->syncSystemItems();

            $assistant = app(SchoolAssistant::class);
            $owing = Guardian::whereHas('students.invoices', fn ($q) => $q->where('status', 'open'))->orderBy('id')->first();
            $guardians = collect([$owing, Guardian::whereHas('students')->whereKeyNot($owing?->id)->orderBy('id')->first()])->filter()->values();
            foreach ([['How much do I owe?', 'Send me the payment link', 'What colour is the uniform on Friday?'],
                ['When does the term end?', 'I want to complain about my son\'s teacher']] as $i => $messages) {
                if (! $guardian = $guardians->get($i)) {
                    continue;
                }
                $conversation = AiConversation::forGuardian($guardian, 'portal');
                foreach ($messages as $text) {
                    $assistant->handle($conversation, $text, 'portal');
                }
            }
            app(MorningRun::class)->summary();
        });
    }

    public function run(SchoolProvisioner $provisioner, CurrentSchool $current): void
    {
        $admin = new User([
            'name' => 'Figuraid Admin',
            'email' => 'admin@figuraid.test',
            'password' => 'password123',
        ]);
        $admin->is_platform_admin = true;
        $admin->save();

        $school = $provisioner->provision([
            'name' => 'Demo Academy Abuja',
            'slug' => 'demo',
            'plan' => 'complete',
            'email' => 'info@demoacademy.test',
            'phone' => '+2348030000000',
            'address' => 'Plot 12, Gwarinpa, Abuja',
            'setup_fee_status' => 'paid',
            'is_founding' => true,
        ], [
            'name' => 'Chief Adaeze Okafor',
            'email' => 'proprietor@demo.test',
            'phone' => '+2348031111111',
        ], sendInvite: false);

        $current->run($school, function () {
            User::where('email', 'proprietor@demo.test')->first()->update(['password' => 'password123']);

            foreach ([
                ['Mr. Emeka Nwosu', 'principal@demo.test', 'principal'],
                ['Mrs. Halima Bello', 'bursar@demo.test', 'bursar'],
                ['Miss Funke Adeyemi', 'admin@demo.test', 'admin_officer'],
            ] as [$name, $email, $role]) {
                User::create(['name' => $name, 'email' => $email, 'password' => 'password123'])->assignRole($role);
            }
        });

        Tours::seedDefaults();
        $this->call(DemoSchoolSeeder::class);
        $this->goLiveDemo($school, $current);
        $this->assistantDemo($school, $current);
        $current->run($school, fn () => $this->call(StoreDemoSeeder::class));
        // Bus tracking is an add-on; the demo school has it.
        $school->modules()->updateOrCreate(['module' => 'bus_tracking'], ['enabled' => true]);
        $school->unsetRelation('modules');
        $current->run($school, fn () => $this->call(TransportDemoSeeder::class));
        $current->run($school, fn () => $this->call(PayrollDemoSeeder::class));
        $current->run($school, fn () => $this->call(AdmissionsDemoSeeder::class));
        $current->run($school, fn () => $this->call(EnquiriesDemoSeeder::class));
        $current->run($school, fn () => $this->call(ChatDemoSeeder::class));
        $current->run($school, fn () => $this->call(CbtDemoSeeder::class));
        $current->run($school, fn () => $this->call(CurriculumDemoSeeder::class));
        // AI insights: this week's briefing (offline model, so a rule-based summary).
        $school->modules()->updateOrCreate(['module' => 'ai_insights'], ['enabled' => true]);
        $current->run($school, fn () => app(WeeklyInsights::class)->run());

        // Back office: account manager and contract records (paper copies, no scan uploaded yet).
        $school->update(['account_manager_id' => $admin->id]);
        $school->contracts()->createMany([
            ['kind' => 'service_agreement', 'title' => 'Service agreement', 'signed_on' => today()->subMonths(11), 'renews_on' => today()->addMonth(), 'notes' => 'Paper copy in the Abuja office file.', 'uploaded_by' => $admin->id],
            ['kind' => 'dpa', 'title' => 'Data processing agreement', 'signed_on' => today()->subMonths(11), 'renews_on' => today()->addMonth(), 'uploaded_by' => $admin->id],
        ]);

        // Multi-campus: a second campus in Kubwa, one proprietor login for both.
        $this->call(CampusDemoSeeder::class);
    }
}
