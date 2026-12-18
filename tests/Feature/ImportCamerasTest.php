<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportCamerasTest extends TestCase
{
    use RefreshDatabase;

    private function import()
    {
        return $this->artisan('cameras:import', ['path' => base_path('tests/fixtures/cameras.kml')]);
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
        $this->artisan('cameras:import', ['path' => 'nope.kml'])
            ->expectsOutputToContain('File not found')
            ->assertFailed();
    }
}
