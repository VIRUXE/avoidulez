<?php

namespace Tests\Feature;

use App\Models\Camera;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RefreshCamerasTest extends TestCase
{
    use RefreshDatabase;

    private string $path = 'storage/app/refresh-test.kml';

    private function useSingleSource(): void
    {
        config(['cameras.sources' => [
            'volunteer' => ['file' => $this->path, 'url' => 'https://example.com/kml'],
        ]]);
    }

    public function test_refresh_fetches_each_source_and_imports_it(): void
    {
        $this->useSingleSource();
        Http::fake(['*' => Http::response(file_get_contents(base_path('tests/fixtures/volunteer-cameras.kml')))]);

        $this->artisan('cameras:refresh')
            ->expectsOutputToContain('volunteer:')
            ->expectsOutputToContain('updated')
            ->assertSuccessful();

        $this->assertFileExists(base_path($this->path));
        $this->assertSame(11, Camera::count());

        unlink(base_path($this->path));
    }

    public function test_a_failed_fetch_keeps_the_old_file_and_fails_the_run(): void
    {
        $this->useSingleSource();
        // The old file is always the last good export.
        file_put_contents(base_path($this->path), '<kml></kml>');
        Http::fake(['*' => Http::response('oops', 500)]);

        $this->artisan('cameras:refresh')
            ->expectsOutputToContain('fetch failed')
            ->assertFailed();

        $this->assertSame('<kml></kml>', file_get_contents(base_path($this->path)));

        unlink(base_path($this->path));
    }

    public function test_a_network_error_is_reported_and_the_run_fails(): void
    {
        $this->useSingleSource();
        file_put_contents(base_path($this->path), '<kml></kml>');
        Http::fake(['*' => fn () => throw new ConnectionException('certificate trouble')]);

        $this->artisan('cameras:refresh')
            ->expectsOutputToContain('fetch failed (HTTP network)')
            ->assertFailed();

        unlink(base_path($this->path));
    }
}
