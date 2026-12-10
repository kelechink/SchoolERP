<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search behind the command palette (Ctrl/⌘ + K): students, parents and
 * staff the signed-in person is allowed to see, in the current school only.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $user = $request->user();
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = ltrim(preg_replace('/\D/', '', $q), '0');
        $results = collect();

        if ($user->can('students.view')) {
            $parts = preg_split('/\s+/', $q);
            Student::with('currentEnrollment.classArm.schoolClass')
                ->where(function ($w) use ($like, $parts) {
                    $w->where('admission_no', 'like', $like)->orWhere(function ($n) use ($parts) {
                        foreach ($parts as $p) {
                            $p = '%'.addcslashes($p, '%_\\').'%';
                            $n->where(fn ($x) => $x->where('first_name', 'like', $p)->orWhere('last_name', 'like', $p)->orWhere('middle_name', 'like', $p));
                        }
                    });
                })
                ->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('last_name')->limit(6)->get()
                ->each(fn (Student $s) => $results->push(['type' => 'Student', 'label' => $s->fullName(),
                    'sub' => trim($s->admission_no.' · '.($s->currentEnrollment?->classArm?->label() ?? ucfirst($s->status)), ' ·'),
                    'url' => route('students.show', $s)]));
        }
        if ($user->can('guardians.view')) {
            Guardian::where(fn ($w) => $w->where('name', 'like', $like)->when(strlen($digits) >= 4, fn ($x) => $x->orWhere('phone', 'like', "%{$digits}%")))
                ->orderBy('name')->limit(4)->get()
                ->each(fn (Guardian $g) => $results->push(['type' => 'Parent', 'label' => $g->name, 'sub' => Phone::local($g->phone), 'url' => route('guardians.show', $g)]));
        }
        if ($user->can('staff.view')) {
            Staff::where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('staff_no', 'like', $like))
                ->orderBy('last_name')->limit(4)->get()
                ->each(fn (Staff $s) => $results->push(['type' => 'Staff', 'label' => $s->fullName(), 'sub' => trim(($s->job_title ?? '').' · '.$s->staff_no, ' ·'), 'url' => route('staff.show', $s)]));
        }

        return response()->json(['results' => $results->values()]);
    }
}
