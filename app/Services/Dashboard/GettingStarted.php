<?php

namespace App\Services\Dashboard;

use App\Models\ClassArm;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;

/** The proprietor's and admin's go-live checklist, shown until every step is done. */
class GettingStarted
{
    /** @return list<array{label: string, done: bool, url: ?string}> */
    public function steps(School $school, User $user): array
    {
        $term = Term::current();
        $can = fn (string $p) => $user->can($p);

        return [
            ['label' => 'Add your logo and colours', 'done' => (bool) $school->logo_path, 'url' => $can('setup.manage') ? route('setup.branding') : null],
            ['label' => 'Set up classes and arms', 'done' => ClassArm::exists(), 'url' => $can('setup.manage') ? route('setup.classes') : null],
            ['label' => 'Add staff and give teachers logins', 'done' => Staff::whereNotNull('user_id')->count() >= 2, 'url' => $can('staff.view') ? route('staff.index') : null],
            ['label' => 'Assign teachers to subjects', 'done' => TeacherAssignment::exists(), 'url' => $can('setup.manage') ? route('setup.classes') : null],
            ['label' => 'Import students', 'done' => Student::exists(), 'url' => $can('imports.run') ? route('imports.create', 'students') : null],
            ['label' => 'Set this term\'s fees', 'done' => $term && FeeStructure::where('term_id', $term->id)->exists(), 'url' => $can('fees.manage') ? route('fees.structure') : null],
            ['label' => 'Generate invoices', 'done' => $term && Invoice::where('term_id', $term->id)->exists(), 'url' => $can('fees.view') ? route('fees.invoices') : null],
            ['label' => 'Invite parents to the portal', 'done' => User::role('parent')->exists(), 'url' => $can('messages.send') ? route('messages.compose') : null],
        ];
    }
}
