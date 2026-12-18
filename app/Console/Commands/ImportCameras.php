<?php

namespace App\Console\Commands;

use App\Services\Cameras\CameraImporter;
use Illuminate\Console\Command;

class ImportCameras extends Command
{
    protected $signature = 'cameras:import {path : Path to the My Maps KML export}';

    protected $description = 'Import or refresh cameras from the London ULEZ KML export';

    public function handle(CameraImporter $importer): int
    {
        $path = $this->argument('path');
        if (! is_file($path) && is_file(base_path($path))) {
            $path = base_path($path);
        }
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        foreach ($importer->import($path) as $name => $count) {
            $this->line("{$name}: {$count}");
        }

        return self::SUCCESS;
    }
}
