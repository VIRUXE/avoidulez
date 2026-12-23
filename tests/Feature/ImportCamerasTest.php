<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportCamerasTest extends TestCase
{
    use RefreshDatabase;

    private function import()
    {
        return $this->artisan('cameras:import', ['paths' => [base_path('tests/fixtures/cameras.kml')]]);
    }

    public function test_import_is_deduplicated_and_rerunnable(): void
    {
        $this->import()->assertSuccessful();
        $this->assertSame(8, Camera::count());
        $this->assertSame(1, Camera::where('source_ref', 18)->count());
        $this->import()->expectsOutputToContain('created: 0')->assertSuccessful();
        $this->assertSame(8, Camera::count());
    }

    public function test_newest_observation_wins_across_layers(): void
    {
        $this->import();
        $c = Camera::where('source_ref', 118)->sole();
        $this->assertSame(CameraStatus::Destroyed, $c->status);
        $this->assertSame('Missing', $c->raw_status);
        $this->assertSame('2024-05-15', $c->last_observed_at->format('Y-m-d'));
        $this->assertFalse($c->locally_modified);
        $this->assertSame('juliemaps', $c->source);
    }

    public function test_statuses_and_fields_are_stored(): void
    {
        $this->import();
        $one = Camera::where('source_ref', 1)->sole();
        $this->assertSame(CameraStatus::Obscured, $one->status);
        $this->assertSame('exp', $one->zone_code);
        $this->assertSame(130, $one->bearing);
        $this->assertSame(CameraStatus::Unknown, Camera::where('source_ref', 4)->sole()->status);
        $this->assertSame(CameraStatus::Live, Camera::where('source_ref', 18)->sole()->status);
        $this->assertSame(CameraStatus::Unknown, Camera::where('source_ref', 2031)->sole()->status);
        $this->assertSame('lez', Camera::where('source_ref', 2031)->sole()->zone_code);
    }

    public function test_import_never_overwrites_locally_modified_rows(): void
    {
        $this->import();
        Camera::where('source_ref', 1)->update(['status' => 'removed', 'locally_modified' => true]);
        $this->import()->expectsOutputToContain('skipped_modified: 1')->assertSuccessful();
        $this->assertSame(CameraStatus::Removed, Camera::where('source_ref', 1)->sole()->status);
    }

    public function test_later_imports_are_kept_in_the_history_but_the_first_is_not(): void
    {
        $this->import();
        $this->assertSame(0, CameraChange::count());

        Camera::where('source_ref', 1)->update(['status' => 'live']);
        Camera::where('source_ref', 18)->delete();
        // A new date alone is not a change to the camera.
        Camera::where('source_ref', 118)->update(['last_observed_at' => '2020-01-01']);
        $this->import();

        $this->assertSame(2, CameraChange::count());
        $changed = Camera::where('source_ref', 1)->sole()->history()->sole();
        $this->assertSame(['live', 'obscured', null], [$changed->before['status'], $changed->after['status'], $changed->user_id]);
        $this->assertNull(Camera::where('source_ref', 18)->sole()->history()->sole()->before);

        $this->import();
        $this->assertSame(2, CameraChange::count());
    }

    public function test_positions_are_kept_to_what_the_database_holds_so_a_rerun_moves_nothing(): void
    {
        $kml = str_replace('<coordinates>', '<coordinates>0.0000004', file_get_contents(base_path('tests/fixtures/cameras.kml')));
        $kml = preg_replace('/<coordinates>0\.0000004\s*(-?\d+\.\d{1,6})\d*,(\d+\.\d{1,6})\d*/', '<coordinates>${1}4,${2}4', $kml);
        $path = tempnam(sys_get_temp_dir(), 'kml');
        file_put_contents($path, $kml);
        $this->artisan('cameras:import', ['paths' => [$path]])->assertSuccessful();

        // What MariaDB does to a decimal(9,6) column; SQLite keeps every digit.
        foreach (Camera::all() as $camera) {
            $this->assertSame([round($camera->lat, 6), round($camera->lng, 6)], [$camera->lat, $camera->lng]);
        }
        $this->artisan('cameras:import', ['paths' => [$path]])->expectsOutputToContain('updated: 0')->assertSuccessful();
        $this->assertSame(0, CameraChange::count());
        unlink($path);
    }

    public function test_bad_rows_are_counted_not_fatal(): void
    {
        $this->import()
            ->expectsOutputToContain('created: 8')
            ->expectsOutputToContain('unparsed: 1')
            ->expectsOutputToContain('skipped_invalid: 2')
            ->assertSuccessful();
    }

    public function test_missing_file_fails_with_a_message(): void
    {
        $this->artisan('cameras:import', ['paths' => ['nope.kml']])
            ->expectsOutputToContain('File not found')
            ->assertFailed();
    }

    public function test_volunteer_maps_merge_into_the_same_cameras(): void
    {
        $this->artisan('cameras:import', ['paths' => [
            base_path('tests/fixtures/cameras.kml'),
            base_path('tests/fixtures/volunteer-cameras.kml'),
        ]])->assertSuccessful();

        // The newer volunteer observation of #30 wins, and the physical
        // descriptors the main list recorded are kept.
        $thirty = Camera::where('source_ref', 30)->sole();
        $this->assertSame(CameraStatus::Destroyed, $thirty->status);
        $this->assertSame('NO CAMERA', $thirty->raw_status);
        $this->assertSame('2024-12-21', $thirty->last_observed_at->format('Y-m-d'));
        $this->assertSame('high', $thirty->mount);
        $this->assertSame('lez', $thirty->zone_code);
        $this->assertSame(135, $thirty->bearing);
        $this->assertSame('BROMLEY', $thirty->borough);

        // #4 keeps its descriptors from the main list, too.
        $four = Camera::where('source_ref', 4)->sole();
        $this->assertSame(CameraStatus::Obscured, $four->status);
        $this->assertSame('traf', $four->mount);
        $this->assertSame('ENFIELD', $four->borough);

        // Cameras only the volunteer maps know about are created.
        $this->assertSame(CameraStatus::Live, Camera::where('source_ref', 5003)->sole()->status);
        $this->assertSame('2026-02-01', Camera::where('source_ref', 5003)->sole()->last_observed_at->format('Y-m-d'));
        $this->assertSame(CameraStatus::Destroyed, Camera::where('source_ref', 54)->sole()->status);
        $this->assertNull(Camera::where('source_ref', 54)->sole()->last_observed_at);

        // The id stuck to its status, and the mistyped year, both come through.
        $this->assertSame(CameraStatus::Live, Camera::where('source_ref', 611)->sole()->status);
        $this->assertSame('2025-09-30', Camera::where('source_ref', 611)->sole()->last_observed_at->format('Y-m-d'));
        $this->assertSame('2025-04-24', Camera::where('source_ref', 3676)->sole()->last_observed_at->format('Y-m-d'));
        $this->assertSame(CameraStatus::Live, Camera::where('source_ref', 612)->sole()->status);
        $this->assertSame('2024-12-30', Camera::where('source_ref', 612)->sole()->last_observed_at->format('Y-m-d'));

        $this->assertSame(17, Camera::count());
    }
}
