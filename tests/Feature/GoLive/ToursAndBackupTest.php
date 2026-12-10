<?php

namespace Tests\Feature\GoLive;

use App\Models\ProductTour;
use App\Models\UserTourProgress;
use App\Support\Tours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ToursAndBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tour_starts_once_per_version_and_can_be_replayed(): void
    {
        Tours::seedDefaults();
        $school = $this->createSchool();
        $proprietor = $this->schoolUser($school, 'proprietor');
        $this->onSchool($school)->actingAs($proprietor);

        $this->get(route('dashboard'))->assertOk()->assertSee('"autostart":"proprietor-dashboard"', false)->assertSee('Welcome to FigureEdu');
        $this->postJson(route('tours.progress', 'proprietor-dashboard'), ['status' => 'skipped'])->assertOk();
        $this->get(route('dashboard'))->assertSee('"autostart":null', false);

        // Replay from the help menu, and Pidgin text when chosen.
        $this->get(route('dashboard', ['tour' => 'proprietor-dashboard']))->assertSee('"autostart":"proprietor-dashboard"', false);
        $this->withCookie('figureedu_lang', 'pcm')->get(route('dashboard'))->assertSee('Make we show you around');

        // Figuraid edits the tour and asks for it to run again.
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $tour = ProductTour::where('key', 'proprietor-dashboard')->first();
        $this->put(route('admin.tours.update', $tour), ['title' => 'Dashboard', 'steps' => '[{"title": "x"}]'])->assertSessionHasErrors('steps');
        $this->put(route('admin.tours.update', $tour), ['title' => 'Dashboard', 'steps' => json_encode([['title' => 'New', 'text' => ['en' => 'New screen']]]), 'rerun' => '1'])->assertRedirect();
        $this->assertSame(2, $tour->fresh()->version);

        $this->onSchool($school)->actingAs($proprietor);
        $this->get(route('dashboard'))->assertSee('"autostart":"proprietor-dashboard"', false)->assertSee('New screen');
        $this->assertSame(1, UserTourProgress::where('user_id', $proprietor->id)->value('version'));
    }

    public function test_other_roles_do_not_get_the_proprietor_tour(): void
    {
        Tours::seedDefaults();
        $school = $this->createSchool();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'cashier'))
            ->get(route('dashboard'))->assertDontSee('Welcome to FigureEdu')->assertSee('"autostart":"staff-dashboard"', false);
    }

    public function test_backup_writes_a_database_dump_and_files_and_prunes_old_ones(): void
    {
        $db = tempnam(sys_get_temp_dir(), 'fe').'.sqlite';
        touch($db);
        config(['database.connections.backup_probe' => ['driver' => 'sqlite', 'database' => $db, 'prefix' => '']]);
        Storage::fake('backups');
        Storage::disk('backups')->put('database-old.sqlite.gz', 'x');
        touch(Storage::disk('backups')->path('database-old.sqlite.gz'), now()->subDays(20)->getTimestamp());

        $this->artisan('figureedu:backup', ['--connection' => 'backup_probe'])->assertSuccessful();

        $files = Storage::disk('backups')->files();
        $this->assertNotContains('database-old.sqlite.gz', $files);
        $this->assertCount(1, preg_grep('/^database-.*\.sqlite\.gz$/', $files));
        $this->assertCount(1, preg_grep('/^files-.*\.zip$/', $files));
        @unlink($db);
    }
}
