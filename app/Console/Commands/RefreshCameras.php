<?php

namespace App\Console\Commands;

use App\Services\Cameras\CameraImporter;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class RefreshCameras extends Command
{
    protected $signature = 'cameras:refresh';

    protected $description = 'Fetch the latest My Maps KML exports and import them';

    public function handle(CameraImporter $importer): int
    {
        $paths = [];
        $failed = false;

        foreach (config('cameras.sources', []) as $name => $source) {
            $path = base_path($source['file']);

            try {
                $response = Http::timeout(60)->get($source['url']);
            } catch (ConnectionException) {
                $response = null;
            }

            if ($response === null || ! $response->successful() || ! str_contains($response->body(), '<kml')) {
                $status = $response?->status() ?? 'network';
                $this->error("{$name}: fetch failed (HTTP {$status})");
                $failed = true;

                // Import what we have: the last good copy of the file.
                if (is_file($path)) {
                    $paths[] = $path;
                }

                continue;
            }

            $previous = is_file($path) ? file_get_contents($path) : null;
            file_put_contents($path, $response->body());
            $paths[] = $path;

            $this->line(sprintf(
                '%s: %d bytes, %s',
                $name,
                strlen($response->body()),
                $previous === $response->body() ? 'unchanged' : 'updated',
            ));
        }

        foreach ($importer->import($paths) as $name => $count) {
            $this->line("{$name}: {$count}");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
