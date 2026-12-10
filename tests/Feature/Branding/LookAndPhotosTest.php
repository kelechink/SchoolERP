<?php

namespace Tests\Feature\Branding;

use App\Http\Controllers\StudentPhotoController;
use App\Models\ClassArm;
use App\Services\People\StudentRegistrar;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LookAndPhotosTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return $extra + ['primary_colour' => '#0b6e4f', 'secondary_colour' => '#f2c14e', 'positions_enabled' => '1',
            'result_publishers' => ['principal'], 'fee_clearance_rule' => 'full'];
    }

    public function test_the_school_colour_themes_the_app_and_the_menu_can_sit_left_right_or_top(): void
    {
        $school = $this->schoolWithStructure();
        $admin = $this->schoolUser($school, 'admin_officer');

        // Default: menu down the left side, in the school's colour.
        $this->onSchool($school)->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('lg:ps-64', false)->assertSee('aria-label="Main"', false)->assertSee('School setup');

        $this->post(route('setup.branding.update'), $this->payload(['nav_position' => 'right']))->assertSessionHasNoErrors();
        $this->assertSame('right', $school->fresh()->setting('nav_position'));
        $this->get(route('dashboard'))->assertSee('lg:pe-64', false)->assertSee('--brand-600: 11 110 79;', false);

        $this->post(route('setup.branding.update'), $this->payload(['nav_position' => 'top']))->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertDontSee('lg:ps-64', false)->assertDontSee('lg:pe-64', false)->assertSee('Dashboard');

        $this->post(route('setup.branding.update'), $this->payload(['nav_position' => 'bottom']))->assertSessionHasErrors('nav_position');
    }

    public function test_pale_brand_colours_are_deepened_so_white_text_stays_readable(): void
    {
        [$r, $g, $b] = array_map('intval', explode(' ', Brand::palette('#ffd700')[600]));
        $this->assertLessThanOrEqual(120, 0.299 * $r + 0.587 * $g + 0.114 * $b);
        $this->assertSame('30 58 138', Brand::palette('#1e3a8a')[600], 'a dark colour is used as it is');
    }

    public function test_photos_upload_in_bulk_by_admission_number_and_one_at_a_time(): void
    {
        Storage::fake('local');
        $school = $this->schoolWithStructure(['jss']);
        $admin = $this->schoolUser($school, 'admin_officer');
        $teacher = $this->schoolUser($school, 'class_teacher');
        [$ada, $bayo] = $this->inSchool($school, function () {
            $arm = ClassArm::first();
            $reg = app(StudentRegistrar::class);

            return [
                $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $arm, [['name' => 'Mrs Obi', 'phone' => '08031111111']]),
                $reg->register(['first_name' => 'Bayo', 'last_name' => 'Ade', 'gender' => 'male'], $arm, [['name' => 'Mr Ade', 'phone' => '08032222222']]),
            ];
        });
        $fileName = str_replace('/', '-', $ada->admission_no).'.jpg';

        $this->onSchool($school)->actingAs($admin)->get(route('students.photos', ['arm' => $ada->currentEnrollment->class_arm_id]))->assertOk()->assertSee('Obi Ada')->assertSee('2 active students have no photo yet');

        $this->post(route('students.photos.bulk'), ['photos' => [
            UploadedFile::fake()->image(strtolower($fileName)), UploadedFile::fake()->image('holiday.jpg'),
        ]])->assertSessionHas('error', fn ($m) => str_contains($m, '1 photo(s) saved') && str_contains($m, 'holiday.jpg'));
        Storage::disk('local')->assertExists($ada->fresh()->photo_path);

        // From the phone camera, one child at a time; the old photo is replaced.
        $this->postJson(route('students.photo.store', $bayo), ['photo' => UploadedFile::fake()->image('p.jpg')])->assertOk()->assertJsonStructure(['url']);
        $first = $bayo->fresh()->photo_path;
        $this->postJson(route('students.photo.store', $bayo), ['photo' => UploadedFile::fake()->image('p.jpg')])->assertOk();
        Storage::disk('local')->assertMissing($first);
        $this->get(route('students.photo', $bayo))->assertOk();

        $this->actingAs($teacher)->get(route('students.photos'))->assertForbidden();
        $this->assertSame('GHS20260001', StudentPhotoController::key('ghs/2026-0001'));
    }
}
