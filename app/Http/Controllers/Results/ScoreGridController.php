<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SyncReceipt;
use App\Models\Term;
use App\Services\Results\ScoreRecorder;
use App\Services\Results\ScoreRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Spreadsheet-style score entry. Each cell saves on change through save();
 * the offline queue replays changes through sync(), where every change has a
 * client id and is applied exactly once.
 */
class ScoreGridController extends Controller
{
    public function __construct(private ScoreRecorder $recorder) {}

    public function show(Request $request, ClassArm $arm, Subject $subject): View
    {
        $term = Term::current();
        abort_if($term === null, 404);
        abort_unless($this->recorder->canEnter($request->user(), $arm, $subject), 403);

        $arm->load('schoolClass.section.components');
        $students = $arm->students($term->academicSession)->get();
        $scores = Score::where(['term_id' => $term->id, 'subject_id' => $subject->id, 'class_arm_id' => $arm->id])->get()
            ->mapWithKeys(fn ($s) => [$s->student_id.'|'.$s->assessment_component_id => $s->value === null ? null : (float) $s->value]);

        return view('results.grid', [
            'term' => $term,
            'arm' => $arm,
            'subject' => $subject,
            'components' => $arm->schoolClass->section->components,
            'students' => $students,
            'scores' => $scores,
            'locked' => ResultPublication::isLocked($term->id, $arm->id),
            'canOverride' => $request->user()->can('results.override'),
        ]);
    }

    public function save(Request $request, ClassArm $arm, Subject $subject): JsonResponse
    {
        $data = $request->validate([
            'student' => ['required', 'string'],
            'component' => ['required', 'integer'],
            'value' => ['nullable'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->apply($request, $arm, $subject, $data);
    }

    /** Offline replay: [{client_id, arm, subject, student, component, value, reason}] */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'changes' => ['required', 'array', 'max:500'],
            'changes.*.client_id' => ['required', 'string', 'max:64'],
            'changes.*.arm' => ['required', 'string'],
            'changes.*.subject' => ['required', 'string'],
            'changes.*.student' => ['required', 'string'],
            'changes.*.component' => ['required', 'integer'],
            'changes.*.value' => ['nullable'],
            'changes.*.reason' => ['nullable', 'string', 'max:255'],
        ]);

        $results = [];

        foreach ($data['changes'] as $change) {
            $receipt = SyncReceipt::where(['user_id' => $request->user()->id, 'client_id' => $change['client_id']])->first();

            if ($receipt) {
                $results[] = ['client_id' => $change['client_id'], 'outcome' => $receipt->outcome, 'message' => $receipt->message, 'duplicate' => true];

                continue;
            }

            $arm = ClassArm::where('ulid', $change['arm'])->first();
            $subject = Subject::where('ulid', $change['subject'])->first();

            $response = $arm && $subject
                ? $this->apply($request, $arm, $subject, $change, $change['client_id'])->getData(true)
                : ['ok' => false, 'message' => 'Class or subject not found.'];

            SyncReceipt::create([
                'user_id' => $request->user()->id,
                'client_id' => $change['client_id'],
                'kind' => 'score',
                'outcome' => $response['ok'] ? 'applied' : 'rejected',
                'message' => $response['ok'] ? null : $response['message'],
            ]);

            $results[] = ['client_id' => $change['client_id'], 'outcome' => $response['ok'] ? 'applied' : 'rejected', 'message' => $response['message'] ?? null];
        }

        return response()->json(['results' => $results]);
    }

    private function apply(Request $request, ClassArm $arm, Subject $subject, array $data, ?string $clientId = null): JsonResponse
    {
        $term = Term::current();
        $student = Student::where('ulid', $data['student'])->first();
        $component = AssessmentComponent::find($data['component']);

        if (! $term || ! $student || ! $component) {
            return response()->json(['ok' => false, 'message' => 'Student or column not found.'], 422);
        }

        try {
            $score = $this->recorder->record(
                $request->user(), $term, $arm, $subject, $student, $component,
                $data['value'] ?? null, $data['reason'] ?? null, $clientId,
            );
        } catch (ScoreRejected $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'value' => $score->value === null ? null : (float) $score->value]);
    }
}
