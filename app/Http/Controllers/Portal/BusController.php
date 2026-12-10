<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\BusAssignment;
use App\Models\BusTrip;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Parents see their own child's bus, and only while it is on a trip. A bus
 * that has not reported for five minutes shows "location unavailable",
 * never an old position.
 */
class BusController extends Controller
{
    /** @return Collection<int, Student> children who ride a school bus */
    private function riders(Request $request): Collection
    {
        $guardians = Guardian::where('user_id', $request->user()->id)->pluck('id');

        return Student::whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardians))->where('status', 'active')
            ->whereIn('id', BusAssignment::pluck('student_id'))->orderBy('first_name')->get();
    }

    public function index(Request $request): View
    {
        $riders = $this->riders($request);
        $child = $riders->firstWhere('ulid', $request->query('child')) ?? $riders->first();

        return view('portal.bus', ['riders' => $riders, 'child' => $child,
            'assignment' => $child ? BusAssignment::with(['route.stops', 'stop'])->where('student_id', $child->id)->first() : null]);
    }

    public function status(Request $request): JsonResponse
    {
        $child = $this->riders($request)->firstWhere('ulid', (string) $request->query('child')) ?? abort(404);
        $assignment = BusAssignment::with('stop')->where('student_id', $child->id)->firstOrFail();
        $kinds = array_keys(array_filter(['morning' => $assignment->morning, 'afternoon' => $assignment->afternoon]));
        $trip = BusTrip::with('bus')->where(['bus_route_id' => $assignment->bus_route_id, 'status' => 'running'])->whereIn('kind', $kinds)
            ->latest('id')->first();

        if (! $trip) {
            return response()->json(['running' => false, 'message' => 'The bus is not on a trip right now.']);
        }
        $events = $trip->events()->where('student_id', $child->id)->get();
        $time = fn ($e) => $e?->happened_at->setTimezone(config('figureedu.timezone'))->format('g:ia');

        return response()->json([
            'running' => true, 'bus' => $trip->bus->name, 'kind' => BusTrip::KINDS[$trip->kind],
            'position' => $trip->position(),
            'message' => $trip->position() ? null : 'Location unavailable. The bus has not reported its position for a few minutes.',
            'boarded' => $time($events->firstWhere('event', 'boarded')), 'dropped' => $time($events->firstWhere('event', 'dropped')),
            'stop' => $assignment->stop ? ['name' => $assignment->stop->name, 'lat' => $assignment->stop->latitude, 'lng' => $assignment->stop->longitude] : null,
        ]);
    }
}
