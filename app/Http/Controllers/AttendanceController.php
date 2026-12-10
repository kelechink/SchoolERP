<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\Staff;
use App\Models\Student;
use App\Models\SyncReceipt;
use App\Services\Attendance\AttendanceRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceRecorder $recorder) {}

    private function today(): Carbon
    {
        return now(config('figureedu.timezone'))->startOfDay();
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $staffId = Staff::where('user_id', $user->id)->value('id');
        $arms = ClassArm::with('schoolClass')
            ->when(! $user->can('attendance.manage'), fn ($q) => $q->where('class_teacher_id', $staffId ?? 0))
            ->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])->values();
        $today = $this->today()->toDateString();

        return view('attendance.index', [
            'arms' => $arms,
            'marked' => AttendanceRecord::whereDate('date', $today)->selectRaw('class_arm_id, count(*) as n, sum(case when status = ? then 1 else 0 end) as absent', ['absent'])
                ->groupBy('class_arm_id')->get()->keyBy('class_arm_id'),
        ]);
    }

    public function show(Request $request, ClassArm $arm): View
    {
        abort_unless($this->recorder->canMark($request->user(), $arm), 403);
        $date = $request->filled('date') ? Carbon::parse($request->string('date'), config('figureedu.timezone'))->startOfDay() : $this->today();
        $term = AttendanceRecorder::termFor($date);
        abort_if($term === null, 404, 'No term set up.');

        $students = $arm->students($term->academicSession)->get();

        return view('attendance.register', [
            'arm' => $arm->load('schoolClass'),
            'date' => $date,
            'term' => $term,
            'students' => $students,
            'records' => AttendanceRecord::whereDate('date', $date->toDateString())->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id'),
            'summary' => AttendanceRecorder::summary($term, $students->pluck('id')->all()),
        ]);
    }

    public function store(Request $request, ClassArm $arm): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date'], 'marks' => ['required', 'array'], 'marks.*' => ['required', 'string']]);
        $ids = Student::whereIn('ulid', array_keys($data['marks']))->pluck('id', 'ulid');
        $marks = collect($data['marks'])->mapWithKeys(fn ($status, $ulid) => isset($ids[$ulid]) ? [$ids[$ulid] => $status] : [])->all();

        try {
            $n = $this->recorder->mark($request->user(), $arm, Carbon::parse($data['date'], config('figureedu.timezone'))->startOfDay(), $marks);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Register saved for {$n} students.");
    }

    /** Offline replay: [{client_id, arm, date, marks: {student ulid: status}}] */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'changes' => ['required', 'array', 'max:100'],
            'changes.*.client_id' => ['required', 'string', 'max:64'],
            'changes.*.arm' => ['required', 'string'],
            'changes.*.date' => ['required', 'date'],
            'changes.*.marks' => ['required', 'array'],
        ]);

        $results = [];
        foreach ($data['changes'] as $change) {
            $receipt = SyncReceipt::where(['user_id' => $request->user()->id, 'client_id' => $change['client_id']])->first();
            if ($receipt) {
                $results[] = ['client_id' => $change['client_id'], 'outcome' => $receipt->outcome, 'message' => $receipt->message, 'duplicate' => true];

                continue;
            }

            $arm = ClassArm::where('ulid', $change['arm'])->first();
            $ids = Student::whereIn('ulid', array_keys($change['marks']))->pluck('id', 'ulid');
            $marks = collect($change['marks'])->mapWithKeys(fn ($s, $u) => isset($ids[$u]) ? [$ids[$u] => (string) $s] : [])->all();

            try {
                throw_unless($arm, new \RuntimeException('Class not found.'));
                $this->recorder->mark($request->user(), $arm, Carbon::parse($change['date'], config('figureedu.timezone'))->startOfDay(), $marks);
                $outcome = ['applied', null];
            } catch (\RuntimeException $e) {
                $outcome = ['rejected', $e->getMessage()];
            }

            SyncReceipt::create(['user_id' => $request->user()->id, 'client_id' => $change['client_id'], 'kind' => 'attendance', 'outcome' => $outcome[0], 'message' => $outcome[1]]);
            $results[] = ['client_id' => $change['client_id'], 'outcome' => $outcome[0], 'message' => $outcome[1]];
        }

        return response()->json(['results' => $results]);
    }
}
