<?php

namespace Tests\Feature\Results;

use App\Models\TraitRating;
use App\Services\Results\ReportCardData;
use App\Support\SchoolTraits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TraitsTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private function save(array $overrides = [])
    {
        return $this->put(route('setup.traits.update'), array_replace([
            'headings' => ['affective' => 'Character', 'psychomotor' => 'Practical skills'],
            'lists' => ['affective' => "Kindness\nHonesty\nKindness", 'psychomotor' => "Football\nDrama"],
            'scale' => [5 => 'Superb', 4 => 'Good', 3 => 'Fair', 2 => 'Weak', 1 => 'Needs help'],
        ], $overrides));
    }

    public function test_the_school_sets_its_own_list_and_class_teachers_and_report_cards_follow_it(): void
    {
        $this->buildClass();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));

        $this->get(route('setup.traits'))->assertOk()->assertSee('Punctuality');
        $this->save()->assertRedirect()->assertSessionHasNoErrors();
        $this->school->refresh();

        $this->inSchool($this->school, function () {
            $this->assertSame(['affective' => ['Kindness', 'Honesty'], 'psychomotor' => ['Football', 'Drama']], SchoolTraits::lists());
        });

        $this->actingAs($this->englishTeacher)->get(route('results.class', $this->arm))
            ->assertOk()->assertSee('Kindness')->assertSee('5 · Superb')->assertDontSee('Punctuality');
        $ada = $this->students[0];
        $this->put(route('results.class.update', $this->arm), ['students' => [
            $ada->id => ['traits' => ['Kindness' => 5, 'Punctuality' => 4, 'Football' => 3]],
        ]])->assertRedirect();

        $this->school->refresh();
        $html = $this->inSchool($this->school, function () use ($ada) {
            $this->assertSame(['Football' => 3, 'Kindness' => 5], TraitRating::orderBy('trait')->pluck('rating', 'trait')->all());
            $card = app(ReportCardData::class)->build($ada, $this->term, false);

            return view('pdf.report-cards', ['cards' => [$card]])->render();
        });
        $this->assertStringContainsString('Character', $html);
        $this->assertStringContainsString('Practical skills', $html);
        $this->assertStringContainsString('Superb', $html);
    }

    public function test_lists_are_capped_reset_works_and_teachers_cannot_edit(): void
    {
        $this->buildClass();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));
        $this->get(route('setup.traits'));

        $this->save(['lists' => ['affective' => implode("\n", range(1, 16)), 'psychomotor' => 'Drama']])->assertSessionHasErrors('lists.affective');
        $this->save()->assertSessionHasNoErrors();
        $this->put(route('setup.traits.update'), ['reset' => 1])->assertRedirect();
        $this->school->refresh();
        $this->inSchool($this->school, fn () => $this->assertSame(config('figureedu.traits'), SchoolTraits::lists()));

        $this->actingAs($this->englishTeacher)->get(route('setup.traits'))->assertForbidden();
        $this->save()->assertForbidden();
    }
}
