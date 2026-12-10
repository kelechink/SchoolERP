<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\Observation;
use App\Models\ResultPublication;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Results\CurriculumProfiles;
use App\Services\Results\ScoreRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Early-years entry: a level (Emerging, Expected, Exceeding…) and a short note per child. */
class ObservationController extends Controller
{
    public function __construct(private ScoreRecorder $recorder) {}

    public function show(Request $request, ClassArm $arm, Subject $subject): View
    {
        [$term, $levels] = $this->guard($request, $arm, $subject);

        return view('results.observations', [
            'term' => $term, 'arm' => $arm, 'subject' => $subject, 'levels' => $levels,
            'students' => $arm->students($term->academicSession)->get(),
            'observations' => Observation::where(['term_id' => $term->id, 'class_arm_id' => $arm->id, 'subject_id' => $subject->id])->get()->keyBy('student_id'),
            'locked' => ResultPublication::isLocked($term->id, $arm->id),
        ]);
    }

    public function save(Request $request, ClassArm $arm, Subject $subject): RedirectResponse
    {
        [$term, $levels] = $this->guard($request, $arm, $subject);
        abort_if(ResultPublication::isLocked($term->id, $arm->id), 422, 'Results are published.');

        $data = $request->validate([
            'rows' => ['array'],
            'rows.*.descriptor' => ['nullable', Rule::in($levels->pluck('grade')->all())],
            'rows.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $students = $arm->students($term->academicSession)->get()->keyBy('ulid');
        $saved = 0;
        foreach ($data['rows'] ?? [] as $ulid => $row) {
            if (! $student = $students->get($ulid)) {
                continue;
            }
            $descriptor = $row['descriptor'] ?? null;
            $note = trim((string) ($row['note'] ?? '')) ?: null;
            $key = ['term_id' => $term->id, 'student_id' => $student->id, 'subject_id' => $subject->id];

            if ($descriptor === null && $note === null) {
                Observation::where($key)->delete();

                continue;
            }
            Observation::updateOrCreate($key, ['class_arm_id' => $arm->id, 'descriptor' => $descriptor, 'note' => $note, 'recorded_by' => $request->user()->id]);
            $saved++;
        }

        return back()->with('status', "Observations saved for {$saved} ".str('child')->plural($saved).'.');
    }

    private function guard(Request $request, ClassArm $arm, Subject $subject): array
    {
        $term = Term::current();
        abort_if($term === null, 404);
        abort_unless($this->recorder->canEnter($request->user(), $arm, $subject), 403);
        $arm->load('schoolClass.section.gradingScale.bands');
        abort_unless(CurriculumProfiles::observes($arm->schoolClass->section), 404);

        return [$term, $arm->schoolClass->section->gradingScale->bands->sortBy('min_score')->values()];
    }
}
