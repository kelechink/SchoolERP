<?php

namespace Database\Seeders;

use App\Models\Bus;
use App\Models\BusAssignment;
use App\Models\BusLocation;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripEvent;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Two Abuja routes with real-world stops, two buses with crews, about 40
 * riders, and yesterday's morning trips (path, boarding and drop-off) so
 * the history and parent views have something to show.
 */
class TransportDemoSeeder extends Seeder
{
    public function run(): void
    {
        $school = [9.0842, 7.4004]; // Gwarinpa, by the school's address
        $routes = [
            'Gwarinpa – Life Camp' => [
                ['Gwarinpa 6th Avenue', 9.1101, 7.4120, '06:40', '15:10'],
                ['Gwarinpa 3rd Avenue', 9.1046, 7.4040, '06:50', '15:20'],
                ['Life Camp junction', 9.0703, 7.4170, '07:05', '15:35'],
                ['Jabi Lake Mall', 9.0659, 7.4258, '07:15', '15:45'],
            ],
            'Kubwa – Dutse' => [
                ['Kubwa Phase 4', 9.1563, 7.3226, '06:30', '15:15'],
                ['Kubwa Arab Road', 9.1471, 7.3369, '06:40', '15:25'],
                ['Dutse Alhaji', 9.1270, 7.3700, '06:55', '15:40'],
            ],
        ];
        $staff = fn ($first) => Staff::where('first_name', $first)->value('id');
        $crews = [['Aliyu', 'Comfort', 'ABJ-482-KW'], ['Ibrahim', null, 'ABJ-117-GW']];
        $students = Student::active()->inRandomOrder()->limit(40)->get()->values();
        $starter = User::whereHas('staff', fn ($q) => $q->where('first_name', 'Aliyu'))->first() ?? User::first();

        foreach (array_keys($routes) as $r => $name) {
            $route = BusRoute::create(['name' => $name, 'notes' => 'Mon–Fri, school days only.']);
            $stops = collect($routes[$name])->map(fn ($s, $k) => $route->stops()->create(['name' => $s[0], 'latitude' => $s[1], 'longitude' => $s[2],
                'morning_time' => $s[3], 'afternoon_time' => $s[4], 'sort' => $k + 1]));
            [$driver, $escort, $plate] = $crews[$r];
            $bus = Bus::create(['name' => 'Bus '.($r + 1), 'plate_number' => $plate, 'capacity' => 30, 'bus_route_id' => $route->id,
                'driver_id' => $staff($driver), 'escort_id' => $escort ? $staff($escort) : null]);

            $riders = $students->slice($r * 22, $r ? 18 : 22)->values();
            foreach ($riders as $k => $s) {
                BusAssignment::create(['student_id' => $s->id, 'bus_route_id' => $route->id, 'bus_stop_id' => $stops[$k % $stops->count()]->id,
                    'morning' => true, 'afternoon' => $k % 7 !== 0]);
            }

            // Yesterday morning: stop to stop, then to school.
            $start = Carbon::yesterday(config('figureedu.timezone'))->setTime(6, 25)->utc();
            $trip = BusTrip::create(['bus_id' => $bus->id, 'bus_route_id' => $route->id, 'kind' => 'morning', 'status' => 'ended',
                'started_by' => $starter->id, 'started_at' => $start, 'ended_at' => $start->copy()->addMinutes(65), 'approached_stops' => $stops->pluck('id')->all()]);
            $points = $stops->map(fn ($s) => [$s->latitude, $s->longitude])->push($school)->values();
            $t = $start->copy();
            foreach ($points as $p => [$lat, $lng]) {
                if ($p > 0) {
                    [$plat, $plng] = $points[$p - 1];
                    for ($step = 1; $step <= 6; $step++) {
                        $t->addSeconds(90);
                        BusLocation::create(['bus_trip_id' => $trip->id, 'latitude' => $plat + ($lat - $plat) * $step / 6, 'longitude' => $plng + ($lng - $plng) * $step / 6, 'accuracy' => 12, 'recorded_at' => $t->copy()]);
                    }
                }
                foreach ($riders as $k => $s) {
                    if (($stops[$k % $stops->count()]->id ?? null) === ($stops[$p]->id ?? -1)) {
                        BusTripEvent::create(['bus_trip_id' => $trip->id, 'student_id' => $s->id, 'event' => 'boarded', 'bus_stop_id' => $stops[$p]->id,
                            'method' => $k % 3 ? 'list' : 'scan', 'user_id' => $starter->id, 'happened_at' => $t->copy()->addSeconds(30 + $k)]);
                    }
                }
            }
            foreach ($riders as $k => $s) {
                BusTripEvent::create(['bus_trip_id' => $trip->id, 'student_id' => $s->id, 'event' => 'dropped', 'bus_stop_id' => $stops[$k % $stops->count()]->id,
                    'method' => 'list', 'user_id' => $starter->id, 'happened_at' => $t->copy()->addMinutes(2)]);
            }
            $trip->update(['last_latitude' => $school[0], 'last_longitude' => $school[1], 'last_located_at' => $t]);
        }
    }
}
