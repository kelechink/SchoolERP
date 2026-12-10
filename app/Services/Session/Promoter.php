<?php

namespace App\Services\Session;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Promotion;
use App\Models\ResultSummary;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * End-of-session promotion. Each student's proposal comes from their
 * average across the session's published terms against the school's
 * promotion_pass_mark: promote, or repeat the class. The final class
 * graduates (alumni). Staff can override any row before applying.
 */
class Promoter
{
    public function __construct(private CurrentSchool $current) {}

    public function passMark(): float
    {
        return (float) $this->current->get()->setting('promotion_pass_mark', 40);
    }

    /** Promotion runs once the session's last term is closed. */
    public function ready(AcademicSession $from): bool
    {
        return (bool) $from->terms()->reorder('number', 'desc')->first()?->isClosed();
    }

    /** @return Collection<int, array{student: Student, from: ClassArm, average: ?float, decision: string, to: ?ClassArm, done: ?Promotion}> */
    public function proposals(AcademicSession $from, AcademicSession $to, ?ClassArm $onlyArm = null): Collection
    {
        $enrollments = Enrollment::with(['student', 'classArm.schoolClass'])
            ->where(['academic_session_id' => $from->id, 'status' => 'active'])
            ->when($onlyArm, fn ($q) => $q->where('class_arm_id', $onlyArm->id))
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->get();

        $termIds = $from->terms()->pluck('id');
        $averages = ResultSummary::whereIn('term_id', $termIds)->whereIn('student_id', $enrollments->pluck('student_id'))
            ->groupBy('student_id')->select('student_id', DB::raw('avg(average) as avg'))->pluck('avg', 'student_id');
        $done = Promotion::where('from_session_id', $from->id)->get()->keyBy('student_id');
        $armsByClass = ClassArm::orderBy('name')->get()->groupBy('school_class_id');
        $pass = $this->passMark();

        return $enrollments->map(function (Enrollment $e) use ($averages, $done, $armsByClass, $pass) {
            $average = isset($averages[$e->student_id]) ? round((float) $averages[$e->student_id], 2) : null;
            $class = $e->classArm->schoolClass;
            $decision = match (true) {
                (bool) $class->is_final => 'graduate',
                $average !== null && $average < $pass => 'repeat',
                default => 'promote',
            };

            return [
                'student' => $e->student, 'from' => $e->classArm, 'average' => $average, 'decision' => $decision,
                'to' => $this->targetArm($e->classArm, $decision, $armsByClass), 'done' => $done->get($e->student_id),
            ];
        })->sortBy(fn ($r) => [$r['from']->schoolClass->level, $r['from']->name, $r['student']->last_name, $r['student']->first_name])->values();
    }

    public function targetArm(ClassArm $from, string $decision, ?Collection $armsByClass = null): ?ClassArm
    {
        $armsByClass ??= ClassArm::orderBy('name')->get()->groupBy('school_class_id');
        $class = match ($decision) {
            'promote' => $from->schoolClass->nextClass(),
            'repeat' => $from->schoolClass,
            default => null,
        };
        if (! $class instanceof SchoolClass) {
            return null;
        }
        $arms = $armsByClass->get($class->id, collect());

        return $arms->firstWhere('name', $from->name) ?? $arms->first();
    }

    /**
     * Apply the proposals with overrides [student_id => decision]. Students
     * already moved are skipped, so applying twice is safe. Returns counts
     * per decision.
     */
    public function apply(AcademicSession $from, AcademicSession $to, User $user, array $overrides = [], ?ClassArm $onlyArm = null): array
    {
        abort_if($from->id === $to->id || $to->starts_on->lte($from->starts_on), 422, 'Promote into a later session.');
        abort_unless($this->ready($from), 422, 'Close the last term of '.$from->name.' before promoting.');
        $counts = array_fill_keys(array_keys(Promotion::DECISIONS), 0);

        DB::transaction(function () use ($from, $to, $user, $overrides, $onlyArm, &$counts) {
            foreach ($this->proposals($from, $to, $onlyArm) as $row) {
                if ($row['done']) {
                    continue;
                }
                $override = $overrides[$row['student']->id] ?? null;
                $decision = array_key_exists((string) $override, Promotion::DECISIONS) ? $override : $row['decision'];
                $target = $decision === $row['decision'] ? $row['to'] : $this->targetArm($row['from'], $decision);
                if (in_array($decision, ['promote', 'repeat'], true) && ! $target) {
                    $decision = 'graduate'; // no class above: the student has finished
                }

                match ($decision) {
                    'promote', 'repeat' => $row['student']->enrollIn($target, $to),
                    'graduate' => $row['student']->update(['status' => 'graduated', 'left_on' => $from->ends_on, 'left_reason' => 'Graduated '.$from->name]),
                    'leave' => $row['student']->update(['status' => 'withdrawn', 'left_on' => $from->ends_on, 'left_reason' => 'Left at the end of '.$from->name]),
                };
                Enrollment::where(['student_id' => $row['student']->id, 'academic_session_id' => $from->id])->update(['status' => ['promote' => 'promoted', 'repeat' => 'repeated'][$decision] ?? 'left']);

                Promotion::create([
                    'from_session_id' => $from->id, 'to_session_id' => $to->id, 'student_id' => $row['student']->id,
                    'from_arm_id' => $row['from']->id, 'to_arm_id' => in_array($decision, ['promote', 'repeat'], true) ? $target->id : null,
                    'decision' => $decision, 'average' => $row['average'], 'overridden' => $decision !== $row['decision'], 'decided_by' => $user->id,
                ]);
                $counts[$decision]++;
            }
            activity()->causedBy($user)->event('promoted')->withProperties($counts)->log("Promotion from {$from->name} to {$to->name}");
        });

        return $counts;
    }
}
