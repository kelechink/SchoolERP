<?php

namespace Database\Seeders;

use App\Models\ClassArm;
use App\Models\Observation;
use App\Models\Section;
use App\Models\Term;
use App\Services\Results\CurriculumProfiles;
use App\Services\Results\ReportDesign;
use Illuminate\Database\Seeder;

/** Early-years observations for Nursery and a designed report card for the secondary sections. */
class CurriculumDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Junior Secondary' => 'nigerian', 'Senior Secondary' => 'nigerian_senior'] as $name => $profile) {
            if ($section = Section::where('name', $name)->first()) {
                CurriculumProfiles::apply($section, $profile);
                $section->update(['report_design' => ReportDesign::normalise([
                    'preset' => 'classic', 'title' => 'Terminal report', 'footer' => 'Knowledge · Discipline · Service',
                    'signatures' => [['role' => 'Class teacher'], ['role' => 'Principal', 'name' => 'Mrs. A. Okonkwo'], ['role' => 'Parent']],
                ])]);
            }
        }

        $nursery = Section::where('name', 'Nursery')->first();
        $term = Term::current();
        if (! $nursery || ! $term) {
            return;
        }
        CurriculumProfiles::apply($nursery, 'early_years');
        $levels = $nursery->fresh('gradingScale.bands')->gradingScale->bands->pluck('grade')->values();
        $notes = [
            'Numeracy' => ['Counts to 20 and matches numerals to groups of objects.', 'Counts to 10; still building number recognition beyond 5.', 'Adds two small groups and explains how.'],
            'Literacy' => ['Recognises most letter sounds and blends simple words.', 'Enjoys stories; beginning to hear initial sounds.', 'Writes own name and some simple words.'],
            'Social Habits' => ['Shares readily and waits for a turn.', 'Settling well; sometimes needs reminders to share.', 'Helps friends and tidies up without being asked.'],
        ];

        ClassArm::whereHas('schoolClass', fn ($q) => $q->where('section_id', $nursery->id))->get()->each(function (ClassArm $arm) use ($term, $levels, $notes) {
            $subjects = $arm->schoolClass->subjects()->whereIn('name', array_keys($notes))->get();
            foreach ($arm->students($term->academicSession)->get() as $i => $student) {
                foreach ($subjects as $j => $subject) {
                    $pick = ($i + $j) % 3;
                    Observation::updateOrCreate(['term_id' => $term->id, 'student_id' => $student->id, 'subject_id' => $subject->id],
                        ['class_arm_id' => $arm->id, 'descriptor' => $levels[$pick % $levels->count()], 'note' => $notes[$subject->name][$pick]]);
                }
            }
        });
    }
}
