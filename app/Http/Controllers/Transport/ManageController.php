<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Bus;
use App\Models\BusAssignment;
use App\Models\BusRoute;
use App\Models\BusStop;
use App\Models\BusTrip;
use App\Models\ClassArm;
use App\Models\Staff;
use App\Models\Student;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Transport office: routes and their stops, buses and crews, which child
 * rides which route, and a live board of buses on the road.
 */
class ManageController extends Controller
{
    public function index(): View
    {
        return view('transport.index', [
            'buses' => Bus::with(['route', 'driver', 'escort'])->where('is_active', true)->orderBy('name')->get(),
            'routes' => BusRoute::with('stops')->where('is_active', true)->get(),
            'riders' => BusAssignment::count(),
        ]);
    }

    /** Positions for the live board (polled). A silent bus has no position, only a warning. */
    public function live(): JsonResponse
    {
        $trips = BusTrip::with(['bus', 'route'])->where('status', 'running')->get();

        return response()->json(['trips' => $trips->map(fn (BusTrip $t) => [
            'bus' => $t->bus->name, 'route' => $t->route?->name, 'kind' => BusTrip::KINDS[$t->kind],
            'started' => $t->started_at->setTimezone(config('figureedu.timezone'))->format('g:ia'),
            'position' => $t->position(), 'stale' => $t->isStale(),
            'last_seen' => $t->last_located_at?->diffForHumans(),
            'on_board' => $t->events()->where('event', 'boarded')->count() - $t->events()->where('event', 'dropped')->count(),
            'url' => route('transport.trips.show', $t),
        ])->values()]);
    }

    public function routes(): View
    {
        return view('transport.routes', ['routes' => BusRoute::withCount(['stops', 'assignments', 'buses'])->orderBy('name')->get()]);
    }

    public function storeRoute(Request $request): RedirectResponse
    {
        $route = BusRoute::create($request->validate(['name' => ['required', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:500']]));

        return redirect()->route('transport.routes.show', $route)->with('status', 'Route added. Now add its stops.');
    }

    public function showRoute(Request $request, BusRoute $busRoute): View
    {
        $session = AcademicSession::current();
        $armId = $request->integer('arm') ?: null;
        $assigned = BusAssignment::pluck('student_id');

        return view('transport.route', [
            'route' => $busRoute->load('stops'),
            'assignments' => BusAssignment::with(['student.currentEnrollment.classArm.schoolClass', 'stop'])->where('bus_route_id', $busRoute->id)->get()
                ->sortBy(fn ($a) => [$a->stop?->sort, $a->student?->last_name]),
            'arms' => ClassArm::with('schoolClass')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])->mapWithKeys(fn ($a) => [$a->id => $a->label()]),
            'armId' => $armId,
            // Children in the chosen class who are not on any route yet.
            'candidates' => $armId ? Student::active()->whereNotIn('id', $assigned)
                ->whereHas('enrollments', fn ($e) => $e->where(['class_arm_id' => $armId, 'academic_session_id' => $session?->id]))
                ->orderBy('last_name')->get() : collect(),
        ]);
    }

    public function updateRoute(Request $request, BusRoute $busRoute): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:500']]);
        $busRoute->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', 'Route saved.');
    }

    private function stopRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180'],
            'morning_time' => ['nullable', 'date_format:H:i'], 'afternoon_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function storeStop(Request $request, BusRoute $busRoute): RedirectResponse
    {
        $data = $request->validate($this->stopRules());
        $busRoute->stops()->create($data + ['sort' => (int) $busRoute->stops()->max('sort') + 1]);

        return back()->with('status', 'Stop added.');
    }

    public function updateStop(Request $request, BusStop $busStop): RedirectResponse
    {
        $data = $request->validate($this->stopRules() + ['sort' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $busStop->update($data + ['sort' => $data['sort'] ?? $busStop->sort]);

        return back()->with('status', 'Stop saved.');
    }

    public function destroyStop(BusStop $busStop): RedirectResponse
    {
        if (BusAssignment::where('bus_stop_id', $busStop->id)->exists()) {
            return back()->with('error', 'Move the children at '.$busStop->name.' to another stop first.');
        }
        $busStop->delete();

        return back()->with('status', 'Stop removed.');
    }

    /** Put children on this route at a stop (morning, afternoon or both). */
    public function assign(Request $request, BusRoute $busRoute): RedirectResponse
    {
        $data = $request->validate([
            'students' => ['required', 'array', 'min:1'], 'students.*' => ['string'],
            'bus_stop_id' => ['required', Rule::exists('bus_stops', 'id')->where('bus_route_id', $busRoute->id)],
            'trips' => ['required', Rule::in(['both', 'morning', 'afternoon'])],
        ]);
        $students = Student::whereIn('ulid', $data['students'])->get();
        DB::transaction(function () use ($students, $busRoute, $data) {
            foreach ($students as $s) {
                BusAssignment::updateOrCreate(['student_id' => $s->id], ['bus_route_id' => $busRoute->id, 'bus_stop_id' => $data['bus_stop_id'],
                    'morning' => $data['trips'] !== 'afternoon', 'afternoon' => $data['trips'] !== 'morning']);
            }
        });

        return back()->with('status', $students->count().' child(ren) put on '.$busRoute->name.'.');
    }

    public function unassign(BusAssignment $busAssignment): RedirectResponse
    {
        $busAssignment->delete();

        return back()->with('status', 'Taken off the route.');
    }

    public function buses(): View
    {
        return view('transport.buses', [
            'buses' => Bus::with(['route', 'driver', 'escort'])->orderBy('name')->get(),
            'routes' => BusRoute::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'staff' => Staff::where('status', 'active')->orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->fullName().($s->job_title ? ' ('.$s->job_title.')' : '')]),
            'perBus' => (int) config('figureedu.billing.bus_per_term_kobo'),
        ]);
    }

    private function busRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'], 'plate_number' => ['nullable', 'string', 'max:20'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:120'],
            'bus_route_id' => ['nullable', Rule::exists('bus_routes', 'id')->where('school_id', app(CurrentSchool::class)->id())],
            'driver_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', app(CurrentSchool::class)->id())],
            'escort_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', app(CurrentSchool::class)->id())],
        ];
    }

    public function storeBus(Request $request): RedirectResponse
    {
        Bus::create($request->validate($this->busRules()));

        return back()->with('status', 'Bus added.');
    }

    public function updateBus(Request $request, Bus $bus): RedirectResponse
    {
        $bus->update($request->validate($this->busRules()) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', 'Bus saved.');
    }

    public function trips(Request $request): View
    {
        return view('transport.trips', [
            'trips' => BusTrip::with(['bus', 'route', 'starter'])->withCount(['events as boarded_count' => fn ($q) => $q->where('event', 'boarded')])
                ->when($request->query('bus'), fn ($q, $b) => $q->whereHas('bus', fn ($bq) => $bq->where('ulid', $b)))
                ->latest('started_at')->paginate(30)->withQueryString(),
            'buses' => Bus::orderBy('name')->pluck('name', 'ulid'),
        ]);
    }

    public function showTrip(BusTrip $busTrip): View
    {
        $busTrip->load(['bus', 'route.stops', 'starter']);

        return view('transport.trip', [
            'trip' => $busTrip,
            'events' => $busTrip->events()->with(['student', 'stop', 'user'])->orderBy('happened_at')->get(),
            'path' => $busTrip->locations()->orderBy('recorded_at')->get(['latitude', 'longitude'])->map(fn ($l) => [(float) $l->latitude, (float) $l->longitude]),
        ]);
    }
}
