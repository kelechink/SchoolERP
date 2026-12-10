<?php

namespace Database\Seeders;

use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\SiteVisit;
use App\Models\User;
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
            'plan' => 'plus',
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
    }
}
