<?php

namespace Database\Seeders;

use App\Models\ClassArm;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\School;
use App\Models\SchoolGroup;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Campus\CampusGroups;
use App\Services\SchoolProvisioner;
use App\Services\StandardStructure;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;

/**
 * Multi-campus demo: Demo Academy gets a second, smaller campus in Kubwa.
 * The proprietor signs in once and switches between the two.
 */
class CampusDemoSeeder extends Seeder
{
    public function run(SchoolProvisioner $provisioner, CurrentSchool $current, CampusGroups $groups): void
    {
        $main = School::where('slug', 'demo')->firstOrFail();
        $group = SchoolGroup::create(['name' => 'Demo Academy Group']);
        $main->update(['school_group_id' => $group->id, 'campus_name' => 'Gwarinpa campus']);

        $kubwa = $provisioner->provision([
            'name' => 'Demo Academy Kubwa', 'slug' => 'demo-kubwa', 'plan' => 'complete',
            'email' => 'kubwa@demoacademy.test', 'phone' => '+2348030000001', 'address' => 'Phase 4, Kubwa, Abuja',
            'setup_fee_status' => 'paid', 'is_founding' => true,
        ], ['name' => 'Mrs. Ngozi Eze', 'email' => 'head@kubwa.test', 'phone' => '+2348032222222'], sendInvite: false);
        $kubwa->update(['school_group_id' => $group->id, 'campus_name' => 'Kubwa campus', 'primary_colour' => $main->primary_colour, 'secondary_colour' => $main->secondary_colour]);

        $current->run($kubwa, function () {
            User::where('email', 'head@kubwa.test')->first()->update(['password' => 'password123']);
            app(StandardStructure::class)->apply(['nursery', 'primary'], ['A'], 2026);
            $term = Term::current();
            mt_srand(77);
            $n = 0;
            foreach (ClassArm::with('schoolClass')->get() as $arm) {
                foreach (range(1, 8) as $i) {
                    $n++;
                    $female = $n % 2 === 0;
                    $student = Student::create([
                        'admission_no' => 'DAK/2026/'.str_pad((string) $n, 3, '0', STR_PAD_LEFT),
                        'first_name' => $female ? DemoSchoolSeeder::FIRST_FEMALE[mt_rand(0, 39)] : DemoSchoolSeeder::FIRST_MALE[mt_rand(0, 39)],
                        'last_name' => DemoSchoolSeeder::SURNAMES[mt_rand(0, 44)],
                        'gender' => $female ? 'female' : 'male', 'status' => 'active', 'admitted_on' => '2026-09-14',
                    ]);
                    $student->enrollIn($arm, $term->academicSession);
                    $invoice = Invoice::create(['student_id' => $student->id, 'term_id' => $term->id, 'number' => 'DAK/INV/'.$n, 'status' => 'open', 'due_on' => $term->starts_on]);
                    $fee = 18_500_000;
                    InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Tuition', 'amount_kobo' => $fee, 'paid_kobo' => [0, $fee / 2, $fee, $fee][mt_rand(0, 3)]]);
                }
            }
            foreach (['Mr. Musa Garba', 'Miss Esther Ojo', 'Mrs. Bukola Ajayi', 'Mr. Samuel Agu', 'Mrs. Hauwa Umar'] as $i => $name) {
                [$title, $first, $last] = explode(' ', $name);
                Staff::create(['staff_no' => 'DAK/S/'.($i + 1), 'title' => $title, 'first_name' => $first, 'last_name' => $last, 'job_title' => 'Class teacher', 'status' => 'active']);
            }
        });

        // One login for the proprietor across both campuses.
        $owner = $current->run($main, fn () => User::where('email', 'proprietor@demo.test')->firstOrFail());
        $groups->linkOwner($owner);
    }
}
