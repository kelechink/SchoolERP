<?php

namespace Tests\Feature\Transport;

use App\Models\Bus;
use App\Models\BusAssignment;
use App\Models\BusLocation;
use App\Models\BusRoute;
use App\Models\BusStop;
use App\Models\BusTrip;
use App\Models\ClassArm;
use App\Models\Message;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Services\People\StudentRegistrar;
use App\Services\Platform\PlatformBilling;
use App\Services\Portal\LoginCodes;
use App\Services\Transport\BusTracker;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Greenfield runs Bus 1 on the Gwarinpa route: stop A (Gwarinpa) and stop B
 * (Life Camp), about 4 km apart. Ada (mother Mrs Obi) gets on at A; Bayo
 * (father Mr Ade) at B. Tunde is in school but not on the bus.
 */
class BusTrackingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $driver;

    private User $office;

    private Student $ada;

    private Student $bayo;

    private Student $tunde;

    private Bus $bus;

    private BusStop $stopA;

    private BusStop $stopB;

    private const A = [9.1046, 7.4040];

    private const B = [9.0703, 7.4170];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->school = $this->schoolWithStructure(['jss'], ['plan' => 'complete', 'name' => 'Greenfield Academy']);
        $this->school->modules()->updateOrCreate(['module' => 'bus_tracking'], ['enabled' => true]);
        $this->school->unsetRelation('modules');
        $this->driver = $this->schoolUser($this->school, 'bus_crew');
        $this->office = $this->schoolUser($this->school, 'admin_officer');
        $this->office->update(['phone' => '08035550000']);

        $this->inSchool($this->school, function () {
            $arm = ClassArm::first();
            $reg = app(StudentRegistrar::class);
            $this->ada = $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $arm, [['name' => 'Mrs Obi', 'phone' => '08031111111']]);
            $this->bayo = $reg->register(['first_name' => 'Bayo', 'last_name' => 'Ade', 'gender' => 'male'], $arm, [['name' => 'Mr Ade', 'phone' => '08032222222']]);
            $this->tunde = $reg->register(['first_name' => 'Tunde', 'last_name' => 'Bello', 'gender' => 'male'], $arm, [['name' => 'Mrs Bello', 'phone' => '08033333333']]);

            $route = BusRoute::create(['name' => 'Gwarinpa']);
            $this->stopA = $route->stops()->create(['name' => 'Gwarinpa 3rd Avenue', 'latitude' => self::A[0], 'longitude' => self::A[1], 'sort' => 1]);
            $this->stopB = $route->stops()->create(['name' => 'Life Camp junction', 'latitude' => self::B[0], 'longitude' => self::B[1], 'sort' => 2]);
            BusAssignment::create(['student_id' => $this->ada->id, 'bus_route_id' => $route->id, 'bus_stop_id' => $this->stopA->id, 'morning' => true, 'afternoon' => true]);
            BusAssignment::create(['student_id' => $this->bayo->id, 'bus_route_id' => $route->id, 'bus_stop_id' => $this->stopB->id, 'morning' => true, 'afternoon' => true]);
            $crew = Staff::create(['staff_no' => 'D1', 'first_name' => 'Musa', 'last_name' => 'Driver']);
            $crew->user()->associate($this->driver)->save();
            $this->bus = Bus::create(['name' => 'Bus 1', 'bus_route_id' => $route->id, 'driver_id' => $crew->id]);
        });
        $this->onSchool($this->school);
    }

    private function messagesTo(string $phone, ?string $kind = null)
    {
        return $this->inSchool($this->school, fn () => Message::where('to', 'like', '%'.substr($phone, 1))->when($kind, fn ($q) => $q->where('kind', $kind))->get());
    }

    private function parent(string $phone): User
    {
        return $this->inSchool($this->school, fn () => app(LoginCodes::class)->userFor(Phone::normalize($phone)));
    }

    private function startTrip(string $kind = 'morning'): BusTrip
    {
        $this->actingAs($this->driver)->post(route('bus.start'), ['bus' => $this->bus->ulid, 'kind' => $kind])->assertRedirect();

        return $this->inSchool($this->school, fn () => BusTrip::latest('id')->first());
    }

    public function test_the_crew_runs_a_morning_trip_and_parents_are_told_at_each_step(): void
    {
        $trip = $this->startTrip();
        $this->get(route('bus.trip', $trip))->assertOk()->assertSee('Ada')->assertSee('Bayo')->assertDontSee('Tunde');

        // Near stop A: Mrs Obi is told the bus is coming; Mr Ade is not (his stop is far).
        $this->postJson(route('bus.location', $trip), ['latitude' => self::A[0] + 0.002, 'longitude' => self::A[1]])->assertOk();
        $this->assertCount(1, $this->messagesTo('08031111111', 'bus_approaching'));
        $this->assertCount(0, $this->messagesTo('08032222222', 'bus_approaching'));
        $approach = $this->messagesTo('08031111111', 'bus_approaching')->first();
        $this->assertStringContainsString('Gwarinpa 3rd Avenue', $approach->body);
        $this->assertNull($approach->send_after, 'bus alerts are not held for quiet hours');

        // Ada boards (ticked on the list).
        $this->postJson(route('bus.mark', $trip), ['student' => $this->ada->ulid, 'event' => 'boarded'])->assertOk()->assertJsonPath('manifest.0.boarded', true);
        $this->assertStringContainsString('Ada boarded the school bus (Bus 1)', $this->messagesTo('08031111111', 'bus_boarded')->first()->body);

        // A double tap or a re-scan changes nothing and sends nothing more.
        $this->postJson(route('bus.mark', $trip), ['student' => 'FE-STU:'.$this->ada->ulid, 'event' => 'boarded', 'method' => 'scan'])->assertOk();
        $this->assertCount(1, $this->messagesTo('08031111111', 'bus_boarded'));

        // Moving on to stop B: Bayo's father is told once, however many positions arrive nearby.
        foreach ([0.003, 0.002, 0.001] as $d) {
            $this->postJson(route('bus.location', $trip), ['latitude' => self::B[0] + $d, 'longitude' => self::B[1]])->assertOk();
        }
        $this->assertCount(1, $this->messagesTo('08032222222', 'bus_approaching'));
        $this->assertCount(1, $this->messagesTo('08031111111', 'bus_approaching'), 'Ada is already on board');

        // At school: Ada is dropped off; she must have boarded first.
        $this->postJson(route('bus.mark', $trip), ['student' => $this->bayo->ulid, 'event' => 'dropped'])->assertStatus(422);
        $this->postJson(route('bus.mark', $trip), ['student' => $this->ada->ulid, 'event' => 'dropped'])->assertOk();
        $this->assertCount(1, $this->messagesTo('08031111111', 'bus_dropped'));

        $this->post(route('bus.end', $trip))->assertRedirect(route('bus.index'));
        $this->assertSame('ended', $trip->fresh()->status);
        $this->postJson(route('bus.location', $trip), ['latitude' => 9.1, 'longitude' => 7.4])->assertStatus(422);
    }

    public function test_a_child_who_is_not_on_the_route_cannot_be_marked(): void
    {
        $trip = $this->startTrip();
        $this->postJson(route('bus.mark', $trip), ['student' => $this->tunde->ulid, 'event' => 'boarded'])
            ->assertStatus(422)->assertJsonValidationErrors('student');
        $this->postJson(route('bus.mark', $trip), ['student' => 'FE-STU:01HXXXXXXXXXXXXXXXXXXXXXXX', 'event' => 'boarded'])->assertStatus(422);
        $this->assertCount(0, $this->messagesTo('08033333333'));
    }

    public function test_a_silent_bus_is_shown_as_unavailable_and_transport_staff_are_told_once(): void
    {
        $trip = $this->startTrip();
        $this->postJson(route('bus.location', $trip), ['latitude' => 9.09, 'longitude' => 7.41])->assertOk();

        $mum = $this->parent('08031111111');
        $this->actingAs($mum)->getJson(route('portal.bus.status', ['child' => $this->ada->ulid]))->assertOk()
            ->assertJsonPath('running', true)->assertJsonPath('position.lat', 9.09);

        $this->travel(6)->minutes();
        $this->actingAs($mum)->getJson(route('portal.bus.status', ['child' => $this->ada->ulid]))->assertOk()
            ->assertJsonPath('position', null)->assertJsonPath('message', fn ($m) => str_contains($m, 'Location unavailable'));

        $tracker = app(BusTracker::class);
        $this->assertSame(1, $tracker->staleCheck(), 'the admin officer (transport.manage, with a phone) is told');
        $this->assertSame(0, $tracker->staleCheck(), 'only once while the bus stays silent');
        $alert = $this->messagesTo('08035550000', 'bus_stale')->first();
        $this->assertStringContainsString('Bus 1: no location for 6 minutes', $alert->body);

        // The office board shows the warning, not an old position.
        $this->actingAs($this->office)->getJson(route('transport.live'))->assertOk()
            ->assertJsonPath('trips.0.stale', true)->assertJsonPath('trips.0.position', null);

        // A fresh position clears it, and a later silence alerts again.
        $this->actingAs($this->driver)->postJson(route('bus.location', $trip), ['latitude' => 9.08, 'longitude' => 7.41])->assertOk();
        $this->travel(6)->minutes();
        $this->assertSame(1, $tracker->staleCheck());
    }

    public function test_parents_see_only_their_own_childs_bus_and_only_during_a_trip(): void
    {
        $mum = $this->parent('08031111111');
        $this->actingAs($mum)->get(route('portal.bus'))->assertOk()->assertSee('Gwarinpa 3rd Avenue');
        $this->actingAs($mum)->getJson(route('portal.bus.status', ['child' => $this->ada->ulid]))->assertJsonPath('running', false);
        $this->actingAs($mum)->getJson(route('portal.bus.status', ['child' => $this->bayo->ulid]))->assertNotFound();

        $tundeMum = $this->parent('08033333333');
        $this->actingAs($tundeMum)->get(route('portal.bus'))->assertOk()->assertSee('None of your children ride the school bus');
        $this->actingAs($tundeMum)->getJson(route('portal.bus.status', ['child' => $this->tunde->ulid]))->assertNotFound();

        // Afternoon-only riders do not see the morning bus.
        $this->inSchool($this->school, fn () => BusAssignment::where('student_id', $this->ada->id)->update(['morning' => false]));
        $this->startTrip('morning');
        $this->actingAs($mum)->getJson(route('portal.bus.status', ['child' => $this->ada->ulid]))->assertJsonPath('running', false);
    }

    public function test_only_the_buses_crew_can_run_it_and_staff_set_up_routes(): void
    {
        $other = $this->schoolUser($this->school, 'bus_crew');
        $this->actingAs($other)->post(route('bus.start'), ['bus' => $this->bus->ulid, 'kind' => 'morning'])->assertNotFound();
        $trip = $this->startTrip();
        $this->actingAs($other)->postJson(route('bus.location', $trip), ['latitude' => 9, 'longitude' => 7])->assertNotFound();
        $this->actingAs($this->driver)->get(route('transport.index'))->assertForbidden();

        $teacher = $this->schoolUser($this->school, 'class_teacher');
        $this->actingAs($teacher)->get(route('bus.index'))->assertForbidden();

        // The office adds a route, a stop, puts Tunde on it and adds a bus.
        $this->actingAs($this->office);
        foreach (['transport.index', 'transport.routes', 'transport.buses', 'transport.trips'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->post(route('transport.routes.store'), ['name' => 'Kubwa'])->assertRedirect();
        $route = $this->inSchool($this->school, fn () => BusRoute::where('name', 'Kubwa')->first());
        $this->post(route('transport.stops.store', $route), ['name' => 'Kubwa market', 'latitude' => 9.15, 'longitude' => 7.32, 'morning_time' => '06:45'])->assertSessionHasNoErrors();
        $stop = $this->inSchool($this->school, fn () => $route->stops()->first());
        $this->post(route('transport.routes.assign', $route), ['students' => [$this->tunde->ulid], 'bus_stop_id' => $stop->id, 'trips' => 'afternoon'])->assertSessionHasNoErrors();
        $this->post(route('transport.routes.assign', $route), ['students' => [$this->tunde->ulid], 'bus_stop_id' => $this->stopA->id, 'trips' => 'both'])->assertSessionHasErrors('bus_stop_id');
        $this->get(route('transport.routes.show', $route))->assertOk()->assertSee('Bello Tunde')->assertSee('Afternoon');
        $this->delete(route('transport.stops.destroy', $stop))->assertSessionHas('error');
        $this->post(route('transport.buses.store'), ['name' => 'Bus 2', 'bus_route_id' => $route->id])->assertSessionHasNoErrors();
        $this->get(route('transport.trips.show', $trip))->assertOk();
    }

    public function test_the_module_is_an_add_on_billed_per_bus(): void
    {
        $quote = app(PlatformBilling::class)->quote($this->school->fresh());
        $this->assertSame(1_500_000, $quote['addons_kobo']);
        $this->assertSame('Bus tracking', $quote['addons'][0]['name']);

        $this->school->modules()->where('module', 'bus_tracking')->update(['enabled' => false]);
        $this->school->unsetRelation('modules');
        $this->assertSame(0, app(PlatformBilling::class)->quote($this->school->fresh())['addons_kobo']);
        $this->actingAs($this->office)->get(route('transport.index'))->assertNotFound();
        $this->actingAs($this->driver)->get(route('bus.index'))->assertNotFound();
    }

    public function test_old_trips_are_pruned_after_thirty_days(): void
    {
        $trip = $this->startTrip();
        $this->postJson(route('bus.location', $trip), ['latitude' => 9.09, 'longitude' => 7.41])->assertOk();
        $this->post(route('bus.end', $trip));
        $this->travel(31)->days();
        $this->assertSame(1, app(BusTracker::class)->prune());
        $this->assertSame(0, BusLocation::withoutGlobalScopes()->count());
    }

    public function test_approach_distance_uses_the_great_circle(): void
    {
        $this->assertEqualsWithDelta(4000, BusTracker::metres(self::A[0], self::A[1], self::B[0], self::B[1]), 300);
        $this->expectException(ValidationException::class);
        $this->inSchool($this->school, fn () => app(BusTracker::class)->startTrip($this->bus, 'evening', $this->driver));
    }
}
