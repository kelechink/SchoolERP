<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\ClassArm;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;

/** Applications at every stage, so the admissions desk has something to work on. */
class AdmissionsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $school = app(CurrentSchool::class)->get();
        $school->putSettings(['admissions' => ['form_fee_kobo' => 500_000, 'open' => true,
            'intro' => "Admission into Creche to SS 2 for the next term is open.\nEntrance tests hold every Saturday at 9am in the school hall."]]);
        $principal = User::where('email', 'principal@demo.test')->first();
        $classes = SchoolClass::orderBy('level')->get()->keyBy('name');
        $rows = [
            ['Amina', 'Yusuf', 'female', 'Nursery 1', 'pending_fee', 4, 'Fatima Yusuf', '08061230001'],
            ['Daniel', 'Okeke', 'male', 'Primary 1', 'new', 6, 'Grace Okeke', '08061230002'],
            ['Tobiloba', 'Adeleke', 'male', 'JSS 1', 'new', 11, 'Kunle Adeleke', '08061230003'],
            ['Chiamaka', 'Nnaji', 'female', 'JSS 1', 'test_scheduled', 11, 'Ifeoma Nnaji', '08061230004'],
            ['Ibrahim', 'Garba', 'male', 'Primary 4', 'test_scheduled', 9, 'Sani Garba', '08061230005'],
            ['Esther', 'Bassey', 'female', 'JSS 2', 'offered', 12, 'Mfon Bassey', '08061230006'],
            ['Samuel', 'Ojo', 'male', 'SS 1', 'rejected', 15, 'Bola Ojo', '08061230007'],
        ];
        foreach ($rows as $i => [$first, $last, $gender, $class, $status, $age, $parent, $phone]) {
            $classModel = $classes[$class] ?? $classes->first();
            $paid = $status !== 'pending_fee';
            $app = Application::create([
                'number' => 'APP/'.now()->year.'/'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT), 'status' => $status,
                'first_name' => $first, 'last_name' => $last, 'gender' => $gender, 'date_of_birth' => now()->subYears($age)->subDays(40 * $i)->toDateString(),
                'school_class_id' => $classModel->id, 'previous_school' => $age > 5 ? 'Kiddies Kingdom School, Kubwa' : null,
                'parent_name' => $parent, 'parent_phone' => $phone, 'relationship' => $gender === 'male' ? 'father' : 'mother', 'address' => 'Gwarinpa Estate, Abuja',
                'consent_at' => now()->subDays(10 - $i), 'fee_kobo' => 500_000, 'fee_method' => $paid ? 'paystack' : null, 'fee_paid_at' => $paid ? now()->subDays(9 - $i) : null,
                'fee_reference' => $paid ? 'FEA-DEMO-'.$i : null,
                'test_at' => in_array($status, ['test_scheduled', 'offered', 'rejected'], true) ? now(config('figureedu.timezone'))->next('Saturday')->setTime(9, 0)->subWeeks($status === 'test_scheduled' ? 0 : 1) : null,
                'test_venue' => in_array($status, ['test_scheduled', 'offered', 'rejected'], true) ? 'School hall' : null,
                'test_score' => in_array($status, ['offered', 'rejected'], true) ? ($status === 'offered' ? 78 : 31) : null,
            ]);
            $app->forceFill(['created_at' => now()->subDays(10 - $i)])->save();
            if ($status === 'offered') {
                $app->update(['offer_class_arm_id' => ClassArm::where('school_class_id', $classModel->id)->value('id'), 'offer_expires_on' => now()->addWeeks(2)->toDateString(),
                    'decided_by' => $principal?->id, 'decided_at' => now()->subDay(), 'accepted_at' => now()]);
            }
            if ($status === 'rejected') {
                $app->update(['decided_by' => $principal?->id, 'decided_at' => now()->subDays(2), 'decision_note' => 'SS 1 is full for this session.']);
            }
        }
    }
}
