<?php

namespace App\Services\Transport;

use App\Models\Bus;
use App\Models\BusAssignment;
use App\Models\BusLocation;
use App\Models\BusStop;
use App\Models\BusTrip;
use App\Models\BusTripEvent;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Live bus trips. The crew's phone sends its position every few seconds while
 * a trip runs; parents get a message when their child boards, when the bus
 * nears their stop and when the child is dropped off. A bus that goes quiet
 * for five minutes is never shown at its old spot: parents see "location
 * unavailable" and transport staff are told once.
 */
class BusTracker
{
    /** How close (metres) counts as "approaching" a stop. */
    public const APPROACH_METRES = 600;

    public const KEEP_DAYS = 30;

    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    public function startTrip(Bus $bus, string $kind, User $user): BusTrip
    {
        if (! array_key_exists($kind, BusTrip::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose morning or afternoon.']);
        }
        if (! $bus->is_active || ! $bus->bus_route_id) {
            throw ValidationException::withMessages(['bus' => 'This bus is not active or has no route.']);
        }

        return DB::transaction(function () use ($bus, $kind, $user) {
            Bus::lockForUpdate()->findOrFail($bus->id);
            if ($running = $bus->runningTrip()) {
                return $running;
            }
            $trip = BusTrip::create(['bus_id' => $bus->id, 'bus_route_id' => $bus->bus_route_id, 'kind' => $kind, 'status' => 'running',
                'started_by' => $user->id, 'started_at' => now(), 'approached_stops' => []]);
            activity()->performedOn($trip)->causedBy($user)->event('bus_trip_started')->log($bus->name.' started its '.$kind.' trip');

            return $trip;
        });
    }

    public function recordLocation(BusTrip $trip, float $lat, float $lng, ?float $accuracy = null): void
    {
        if (! $trip->isRunning()) {
            throw ValidationException::withMessages(['trip' => 'This trip has ended.']);
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw ValidationException::withMessages(['latitude' => 'That is not a valid position.']);
        }

        BusLocation::create(['bus_trip_id' => $trip->id, 'latitude' => $lat, 'longitude' => $lng, 'accuracy' => $accuracy, 'recorded_at' => now()]);
        $trip->update(['last_latitude' => $lat, 'last_longitude' => $lng, 'last_located_at' => now(), 'stale_alerted_at' => null]);

        $this->approachAlerts($trip->fresh(), $lat, $lng);
    }

    /** Tell parents once per stop when the bus comes within range of it. */
    private function approachAlerts(BusTrip $trip, float $lat, float $lng): void
    {
        $done = $trip->approached_stops ?? [];
        $stops = BusStop::where('bus_route_id', $trip->bus_route_id)->whereNotIn('id', $done)->get();
        foreach ($stops as $stop) {
            if (self::metres($lat, $lng, $stop->latitude, $stop->longitude) > self::APPROACH_METRES) {
                continue;
            }
            $done[] = $stop->id;
            foreach ($this->waitingAt($trip, $stop) as $student) {
                $this->messenger->toGuardians($student, Templates::render('bus_approaching', [
                    'bus' => $trip->bus->name, 'stop' => $stop->name, 'school' => $this->current->get()->name,
                ]), 'bus_approaching', ['immediate' => true]);
            }
        }
        $trip->update(['approached_stops' => array_values(array_unique($done))]);
    }

    /**
     * Who cares that the bus is near this stop: in the morning, children due
     * to be picked up there and not yet on; in the afternoon, children on
     * board who get off there.
     *
     * @return Collection<int, Student>
     */
    private function waitingAt(BusTrip $trip, BusStop $stop): Collection
    {
        $assigned = BusAssignment::where(['bus_route_id' => $trip->bus_route_id, 'bus_stop_id' => $stop->id, $trip->kind => true])->pluck('student_id');
        $boarded = $trip->events()->where('event', 'boarded')->pluck('student_id');
        $dropped = $trip->events()->where('event', 'dropped')->pluck('student_id');
        $ids = $trip->kind === 'morning'
            ? $assigned->diff($boarded)
            : $assigned->intersect($boarded)->diff($dropped);

        return Student::whereIn('id', $ids)->with('guardians')->get();
    }

    public function board(BusTrip $trip, Student $student, User $user, string $method = 'list'): BusTripEvent
    {
        return $this->mark($trip, $student, 'boarded', $user, $method);
    }

    public function drop(BusTrip $trip, Student $student, User $user, string $method = 'list'): BusTripEvent
    {
        if (! $trip->events()->where(['student_id' => $student->id, 'event' => 'boarded'])->exists()) {
            throw ValidationException::withMessages(['student' => $student->fullName().' was not marked as boarded on this trip.']);
        }

        return $this->mark($trip, $student, 'dropped', $user, $method);
    }

    private function mark(BusTrip $trip, Student $student, string $event, User $user, string $method): BusTripEvent
    {
        if (! $trip->isRunning()) {
            throw ValidationException::withMessages(['trip' => 'This trip has ended.']);
        }
        $assignment = BusAssignment::where(['student_id' => $student->id, 'bus_route_id' => $trip->bus_route_id])->first();
        if (! $assignment) {
            throw ValidationException::withMessages(['student' => $student->fullName().' is not on this bus route.']);
        }
        if ($existing = $trip->events()->where(['student_id' => $student->id, 'event' => $event])->first()) {
            return $existing; // marking twice (a double tap, a re-scan) changes nothing
        }

        $row = BusTripEvent::create(['bus_trip_id' => $trip->id, 'student_id' => $student->id, 'event' => $event,
            'bus_stop_id' => $assignment->bus_stop_id, 'method' => $method === 'scan' ? 'scan' : 'list', 'user_id' => $user->id, 'happened_at' => now()]);

        $time = now()->setTimezone(config('figureedu.timezone'))->format('g:ia');
        $this->messenger->toGuardians($student, Templates::render($event === 'boarded' ? 'bus_boarded' : 'bus_dropped', [
            'student' => $student->first_name, 'bus' => $trip->bus->name, 'stop' => $assignment->stop?->name ?? 'school',
            'time' => $time, 'school' => $this->current->get()->name,
        ]), 'bus_'.$event, ['immediate' => true]);

        return $row;
    }

    public function endTrip(BusTrip $trip, User $user): void
    {
        if (! $trip->isRunning()) {
            return;
        }
        $trip->update(['status' => 'ended', 'ended_at' => now()]);
        activity()->performedOn($trip)->causedBy($user)->event('bus_trip_ended')->log($trip->bus->name.' ended its '.$trip->kind.' trip');
    }

    /** Students for the crew's list on this trip, with what has happened so far. */
    public function manifest(BusTrip $trip): Collection
    {
        $events = $trip->events()->get()->groupBy('student_id');

        return BusAssignment::with(['student', 'stop'])->where(['bus_route_id' => $trip->bus_route_id, $trip->kind => true])->get()
            ->filter(fn ($a) => $a->student)
            ->sortBy(fn ($a) => [$a->stop?->sort ?? 999, $a->student->last_name])
            ->map(fn ($a) => [
                'id' => $a->student->ulid, 'name' => $a->student->fullName(), 'admission_no' => $a->student->admission_no,
                'stop' => $a->stop?->name, 'boarded' => $events->get($a->student_id)?->contains('event', 'boarded') ?? false,
                'dropped' => $events->get($a->student_id)?->contains('event', 'dropped') ?? false,
            ])->values();
    }

    /** Every minute: tell transport staff once about running trips gone silent. Returns alerts sent. */
    public function staleCheck(): int
    {
        $sent = 0;
        $trips = BusTrip::withoutGlobalScope(SchoolScope::class)->where('status', 'running')->whereNull('stale_alerted_at')->get();
        foreach ($trips as $trip) {
            $school = School::find($trip->school_id);
            if (! $school) {
                continue;
            }
            $sent += $this->current->run($school, function () use ($trip, $school) {
                $trip = BusTrip::find($trip->id);
                if (! $trip->isStale()) {
                    return 0;
                }
                $trip->update(['stale_alerted_at' => now()]);
                $minutes = (int) ($trip->last_located_at ?? $trip->started_at)->diffInMinutes(now());
                $n = 0;
                foreach ($this->transportStaff($school) as $user) {
                    $this->messenger->send($user->phone, "{$trip->bus->name}: no location for {$minutes} minutes on the {$trip->kind} trip. Parents see \"location unavailable\". Call the crew. {$school->name}", 'bus_stale', ['channel' => 'sms', 'immediate' => true]);
                    $n++;
                }

                return $n;
            });
        }

        return $sent;
    }

    /** @return Collection<int, User> */
    public function transportStaff(School $school): Collection
    {
        return User::where(['school_id' => $school->id, 'is_active' => true])->whereNotNull('phone')->get()
            ->filter(fn (User $u) => $u->can('transport.manage'))->values();
    }

    /** Daily: drop trip history older than 30 days. Returns trips removed. */
    public function prune(): int
    {
        $old = BusTrip::withoutGlobalScope(SchoolScope::class)->where('started_at', '<', now()->subDays(self::KEEP_DAYS))->where('status', 'ended');
        $ids = $old->pluck('id');
        BusLocation::withoutGlobalScope(SchoolScope::class)->whereIn('bus_trip_id', $ids)->delete();
        BusTripEvent::withoutGlobalScope(SchoolScope::class)->whereIn('bus_trip_id', $ids)->delete();

        return BusTrip::withoutGlobalScope(SchoolScope::class)->whereIn('id', $ids)->delete();
    }

    /** Great-circle distance in metres. */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
