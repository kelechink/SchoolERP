<?php

namespace Tests\Feature\People;

use App\Models\ClassArm;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_people_the_user_may_see_in_their_school_only(): void
    {
        Queue::fake();
        $school = $this->schoolWithStructure();
        $other = $this->schoolWithStructure(['jss'], ['slug' => 'other']);
        foreach ([$school, $other] as $s) {
            $this->inSchool($s, fn () => app(StudentRegistrar::class)->register(['first_name' => 'Chiamaka', 'last_name' => 'Okoro', 'gender' => 'female'],
                ClassArm::first(), [['name' => 'Mrs Okoro', 'phone' => '08035550000']]));
        }

        $principal = $this->schoolUser($school, 'principal');
        $res = $this->onSchool($school)->actingAs($principal)->getJson(route('search', ['q' => 'okoro chia']))->assertOk()->json('results');
        $this->assertSame(['Student'], array_column($res, 'type'));
        $this->assertSame('Okoro Chiamaka', $res[0]['label']);
        $this->assertStringContainsString('/students/', $res[0]['url']);

        $byPhone = $this->getJson(route('search', ['q' => '0803 555 0000']))->json('results');
        $this->assertSame(['Parent'], array_column($byPhone, 'type'));
        $this->assertSame([], $this->getJson(route('search', ['q' => 'o']))->json('results'));

        // The palette is on every staff page.
        $this->get(route('dashboard'))->assertSee('commandPalette(', false);

        // A storekeeper without access to people finds nothing.
        $this->actingAs($this->schoolUser($school, 'storekeeper'))->getJson(route('search', ['q' => 'okoro']))->assertOk()
            ->assertExactJson(['results' => []]);
    }
}
