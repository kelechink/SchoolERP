<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\SchoolProvisioner;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;

/**
 * Local demo data. Every seeded password is "password123" — never run this
 * against production.
 */
class DatabaseSeeder extends Seeder
{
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

        $this->call(DemoSchoolSeeder::class);
    }
}
