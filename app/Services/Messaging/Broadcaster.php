<?php

namespace App\Services\Messaging;

use App\Http\Controllers\Fees\DebtorsController;
use App\Models\Broadcast;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Collection;

/** Sends one message to an audience: all parents, a class, an arm, parents who owe, or staff. */
class Broadcaster
{
    public function __construct(private Messenger $messenger) {}

    /** @return array<string, string> audience key => label */
    public static function audiences(): array
    {
        $out = ['all_parents' => 'All parents', 'debtors' => 'Parents who owe fees', 'staff' => 'All staff'];
        foreach (SchoolClass::orderBy('level')->get() as $class) {
            $out['class:'.$class->id] = 'Parents in '.$class->name;
        }

        return $out;
    }

    /** @return Collection<int, array{phone: string, guardian_id: ?int}> one entry per phone */
    public function recipients(string $audience): Collection
    {
        if ($audience === 'staff') {
            return Staff::where('status', 'active')->whereNotNull('phone')->pluck('phone')->unique()
                ->map(fn ($p) => ['phone' => $p, 'guardian_id' => null])->values();
        }

        $studentIds = match (true) {
            $audience === 'debtors' => DebtorsController::rows()->pluck('student.id'),
            str_starts_with($audience, 'class:') => Enrollment::where('academic_session_id', Term::current()?->academic_session_id)
                ->whereHas('classArm', fn ($q) => $q->where('school_class_id', (int) substr($audience, 6)))
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))->pluck('student_id'),
            default => Student::where('status', 'active')->pluck('id'),
        };

        return Guardian::whereHas('students', fn ($q) => $q->whereIn('students.id', $studentIds))->get(['id', 'phone'])
            ->unique('phone')->map(fn ($g) => ['phone' => $g->phone, 'guardian_id' => $g->id])->values();
    }

    public function send(User $by, string $audience, string $body, string $channel): Broadcast
    {
        $recipients = $this->recipients($audience);
        $broadcast = Broadcast::create(['audience' => $audience, 'channel' => $channel, 'body' => $body, 'recipients_count' => $recipients->count(), 'created_by' => $by->id]);

        foreach ($recipients as $r) {
            $this->messenger->send($r['phone'], $body, 'broadcast', ['guardian_id' => $r['guardian_id'], 'broadcast_id' => $broadcast->id, 'channel' => $channel]);
        }
        activity()->performedOn($broadcast)->event('sent')->withProperties(['audience' => $audience, 'count' => $recipients->count()])->log('Broadcast sent');

        return $broadcast;
    }
}
