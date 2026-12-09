<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The daily class register. Class teachers mark their own arms; roles with
 * attendance.manage mark any. Parents of students marked absent or late
 * today get one alert (if the school has alerts on).
 */
class AttendanceRecorder
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    public function canMark(User $user, ClassArm $arm): bool
    {
        if ($user->can('attendance.manage')) {
            return true;
        }

        return $user->can('attendance.take') && $arm->class_teacher_id !== null
            && Staff::where('user_id', $user->id)->value('id') === $arm->class_teacher_id;
    }

    public static function termFor(Carbon $date): ?Term
    {
        return Term::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first() ?? Term::current();
    }

    /**
     * @param  array<int, string>  $marks  student id => status
     * @return int records saved
     */
    public function mark(User $user, ClassArm $arm, Carbon $date, array $marks): int
    {
        if (! $this->canMark($user, $arm)) {
            throw new RuntimeException("You cannot take the register for {$arm->label()}.");
        }
        $today = now(config('figureedu.timezone'))->startOfDay();
        if ($date->greaterThan($today)) {
            throw new RuntimeException('You cannot mark attendance for a future date.');
        }
        if ($date->lessThan($today->copy()->subDays(14)) && ! $user->can('attendance.manage')) {
            throw new RuntimeException('Registers older than two weeks can only be changed by the admin office.');
        }
        $term = self::termFor($date);
        if (! $term) {
            throw new RuntimeException('No term covers this date.');
        }

        $enrolled = Enrollment::where(['class_arm_id' => $arm->id, 'academic_session_id' => $term->academic_session_id])->pluck('student_id')->flip();
        $saved = 0;
        $alerts = [];

        DB::transaction(function () use ($marks, $enrolled, $arm, $term, $date, $user, &$saved, &$alerts) {
            foreach ($marks as $studentId => $status) {
                if (! isset($enrolled[$studentId]) || ! array_key_exists($status, AttendanceRecord::STATUSES)) {
                    continue;
                }
                $record = AttendanceRecord::updateOrCreate(
                    ['student_id' => $studentId, 'date' => $date->toDateString()],
                    ['class_arm_id' => $arm->id, 'term_id' => $term->id, 'status' => $status, 'marked_by' => $user->id],
                );
                $saved++;
                if (in_array($status, ['absent', 'late'], true) && $record->alert_sent_at === null) {
                    $alerts[] = $record;
                }
            }
        });

        $school = $this->current->get();
        if ($school->setting('absence_alerts') && $school->hasModule('communication') && $date->isSameDay($today)) {
            foreach ($alerts as $record) {
                $student = Student::find($record->student_id);
                $this->messenger->toGuardians($student, Templates::render('absence', [
                    'student' => $student->first_name.' '.$student->last_name, 'status' => $record->status,
                    'school' => $school->name, 'date' => $date->format('j M'), 'phone' => $school->phone,
                ]), 'absence');
                $record->update(['alert_sent_at' => now()]);
            }
        }

        return $saved;
    }

    /** @return array<int, array{present:int, absent:int, late:int, excused:int}> student id => counts this term */
    public static function summary(Term $term, array $studentIds): array
    {
        $rows = AttendanceRecord::where('term_id', $term->id)->whereIn('student_id', $studentIds)
            ->groupBy('student_id', 'status')->selectRaw('student_id, status, count(*) as n')->get();

        $out = [];
        foreach ($studentIds as $id) {
            $out[$id] = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        }
        foreach ($rows as $r) {
            $out[$r->student_id][$r->status] = (int) $r->n;
        }

        return $out;
    }
}
