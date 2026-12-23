<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraChange;

class CameraImporter
{
    public function __construct(private KmlCameraParser $parser, private StatusMapper $statuses) {}

    /**
     * @param string|array<string> $paths One KML export, or several: rows with
     *                                   the same id are merged across files and
     *                                   the newest observation wins.
     * @return array{created:int, updated:int, skipped_modified:int, unparsed:int, skipped_invalid:int}
     */
    public function import(string|array $paths): array
    {
        $paths = is_array($paths) ? array_values($paths) : [$paths];

        // One camera per id: the newest observation wins, and a row we could
        // parse always beats one we could not.
        /** @var array<int, ParsedCamera> $best */
        $best = [];
        // The newest row that knew the camera's physical build, for the
        // descriptors a bare update leaves out.
        /** @var array<int, ParsedCamera> $described */
        $described = [];
        $skippedInvalid = 0;
        foreach ($paths as $path) {
            foreach ($this->parser->parse($path) as $row) {
                $current = $best[$row->sourceRef] ?? null;
                if ($current === null || $this->beats($row, $current)) {
                    $best[$row->sourceRef] = $row;
                }
                if ($row->mount !== null) {
                    $known = $described[$row->sourceRef] ?? null;
                    if ($known === null || $this->beats($row, $known)) {
                        $described[$row->sourceRef] = $row;
                    }
                }
            }
            $skippedInvalid += $this->parser->invalidCount();
        }

        $counts = [
            'created' => 0, 'updated' => 0, 'skipped_modified' => 0,
            'unparsed' => 0, 'skipped_invalid' => $skippedInvalid,
        ];

        $existing = Camera::where('source', Camera::SOURCE_JULIEMAPS)->get()->keyBy('source_ref');
        // Filling an empty list is not news; what changes in it afterwards is.
        $firstImport = $existing->isEmpty();

        foreach ($best as $ref => $row) {
            if (! $row->parsed) {
                $counts['unparsed']++;
            }

            $camera = $existing->get($ref);
            if ($camera?->locally_modified) {
                $counts['skipped_modified']++;

                continue;
            }

            $values = [
                // As many decimals as the database keeps, or every import would seem to move the camera.
                'lat' => round($row->lat, 6),
                'lng' => round($row->lng, 6),
                'status' => $this->statuses->map($row->rawStatus),
                'raw_status' => $row->rawStatus,
                'mount' => $row->mount,
                'zone_code' => $row->zoneCode,
                'borough' => $row->borough,
                'bearing' => $row->bearing,
                'last_observed_at' => $row->observedAt,
                'raw_name' => $row->rawName,
            ];

            // Physical descriptors the winning row leaves out fall back to
            // the newest row that recorded them, then to the stored row.
            $describedRow = $described[$ref] ?? null;
            foreach (['mount' => 'mount', 'zone_code' => 'zoneCode', 'borough' => 'borough', 'bearing' => 'bearing'] as $column => $property) {
                $values[$column] ??= $describedRow?->$property ?? $camera?->{$column};
            }

            if ($camera) {
                $before = $camera->editableSnapshot();
                $camera->fill($values);
                if ($camera->isDirty()) {
                    $camera->save();
                    $counts['updated']++;
                    if ($camera->editableSnapshot() != $before) {
                        $this->record($camera, $before);
                    }
                }
            } else {
                $camera = Camera::create($values + ['source' => Camera::SOURCE_JULIEMAPS, 'source_ref' => $ref]);
                if (! $firstImport) {
                    $this->record($camera, null);
                }
                $counts['created']++;
            }
        }

        return $counts;
    }

    /** No user: the change came from a community map, not from a person here. */
    private function record(Camera $camera, ?array $before): void
    {
        CameraChange::create([
            'camera_id' => $camera->id,
            'before' => $before,
            'after' => $camera->editableSnapshot(),
        ]);
    }

    private function beats(ParsedCamera $a, ParsedCamera $b): bool
    {
        if ($a->parsed !== $b->parsed) {
            return $a->parsed;
        }
        if ($a->observedAt === null) {
            return false;
        }

        return $b->observedAt === null || $a->observedAt->greaterThan($b->observedAt);
    }
}
