<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\BusTrip;
use App\Models\Student;
use App\Models\User;
use App\Services\Transport\BusTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The driver's or escort's phone: start the trip, keep the page open so it
 * shares the bus's position, tick children on and off (or scan their ID
 * card), and end the trip. Needs a connection: positions are live or not
 * at all.
 */
class CrewController extends Controller
{
    public function __construct(private BusTracker $tracker) {}

    /** Buses this person crews; transport staff can run any bus. */
    private function myBuses(User $user)
    {
        $q = Bus::with('route')->where('is_active', true)->whereNotNull('bus_route_id');
        if (! $user->can('transport.manage')) {
            // A bus with no crew named can be run by any bus crew member.
            $staffId = $user->staff?->id;
            $q->where(function ($w) use ($staffId) {
                $w->where(fn ($n) => $n->whereNull('driver_id')->whereNull('escort_id'));
                if ($staffId) {
                    $w->orWhere('driver_id', $staffId)->orWhere('escort_id', $staffId);
                }
            });
        }

        return $q->orderBy('name')->get();
    }

    private function mine(Request $request, BusTrip $trip): BusTrip
    {
        abort_unless($this->myBuses($request->user())->contains('id', $trip->bus_id), 404);

        return $trip;
    }

    public function index(Request $request): View|RedirectResponse
    {
        $buses = $this->myBuses($request->user());
        $running = BusTrip::whereIn('bus_id', $buses->pluck('id'))->where('status', 'running')->latest('id')->first();
        if ($running && $buses->count() === 1) {
            return redirect()->route('bus.trip', $running);
        }
        $hour = (int) now()->setTimezone(config('figureedu.timezone'))->format('G');

        return view('transport.crew-start', ['buses' => $buses, 'running' => BusTrip::with('bus')->whereIn('bus_id', $buses->pluck('id'))->where('status', 'running')->get(),
            'kind' => $hour < 12 ? 'morning' : 'afternoon']);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate(['bus' => ['required', 'string'], 'kind' => ['required', Rule::in(array_keys(BusTrip::KINDS))]]);
        $bus = $this->myBuses($request->user())->firstWhere('ulid', $data['bus']) ?? abort(404);
        $trip = $this->tracker->startTrip($bus, $data['kind'], $request->user());

        return redirect()->route('bus.trip', $trip);
    }

    public function trip(Request $request, BusTrip $busTrip): View|RedirectResponse
    {
        $this->mine($request, $busTrip);
        if (! $busTrip->isRunning()) {
            return redirect()->route('bus.index')->with('status', 'That trip has ended.');
        }

        return view('transport.crew-trip', ['trip' => $busTrip->load('bus', 'route.stops'), 'manifest' => $this->tracker->manifest($busTrip)]);
    }

    public function location(Request $request, BusTrip $busTrip): JsonResponse
    {
        $this->mine($request, $busTrip);
        $data = $request->validate(['latitude' => ['required', 'numeric'], 'longitude' => ['required', 'numeric'], 'accuracy' => ['nullable', 'numeric', 'min:0']]);
        $this->tracker->recordLocation($busTrip, (float) $data['latitude'], (float) $data['longitude'], isset($data['accuracy']) ? (float) $data['accuracy'] : null);

        return response()->json(['ok' => true]);
    }

    /** Mark a child on or off, from the list or by scanning the QR code on their ID card. */
    public function mark(Request $request, BusTrip $busTrip): JsonResponse
    {
        $this->mine($request, $busTrip);
        $data = $request->validate(['student' => ['required', 'string', 'max:80'], 'event' => ['required', Rule::in(['boarded', 'dropped'])], 'method' => ['nullable', Rule::in(['scan', 'list'])]]);
        $ulid = str_starts_with($data['student'], 'FE-STU:') ? substr($data['student'], 7) : $data['student'];
        $student = Student::where('ulid', $ulid)->first();
        if (! $student) {
            return response()->json(['message' => 'That card is not one of this school\'s students.'], 422);
        }
        $data['event'] === 'boarded'
            ? $this->tracker->board($busTrip, $student, $request->user(), $data['method'] ?? 'list')
            : $this->tracker->drop($busTrip, $student, $request->user(), $data['method'] ?? 'list');

        return response()->json(['manifest' => $this->tracker->manifest($busTrip), 'name' => $student->fullName()]);
    }

    public function end(Request $request, BusTrip $busTrip): RedirectResponse
    {
        $this->mine($request, $busTrip);
        $this->tracker->endTrip($busTrip, $request->user());

        return redirect()->route('bus.index')->with('status', $busTrip->bus->name.' trip ended. Thank you.');
    }
}
