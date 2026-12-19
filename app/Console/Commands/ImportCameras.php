<?php

namespace App\Console\Commands;

use App\Services\Cameras\CameraImporter;
use Illuminate\Console\Command;

class ImportCameras extends Command
{
    protected $signature = 'cameras:import {paths* : Paths to the My Maps KML exports}';

    protected $description = 'Import or refresh cameras from the London ULEZ KML exports';

    public function handle(CameraImporter $importer): int
    {
        $paths = [];
        foreach ((array) $this->argument('paths') as $path) {
            if (! is_file($path) && is_file(base_path($path))) {
                $path = base_path($path);
            }
            if (! is_file($path)) {
                $this->error("File not found: {$path}");

                return self::FAILURE;
            }
            $paths[] = $path;
        }

        if ($paths === []) {
            $this->error('No files given.');

            return self::FAILURE;
        }

        foreach ($importer->import($paths) as $name => $count) {
            $this->line("{$name}: {$count}");
        }

        return self::SUCCESS;
    }
}
