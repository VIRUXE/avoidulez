<?php

namespace App\Services\Cameras;

use App\Models\Camera;

class CameraImporter
{
    public function __construct(private KmlCameraParser $parser, private StatusMapper $statuses) {}

    /**
     * @return array{created:int, updated:int, skipped_modified:int, unparsed:int, skipped_invalid:int}
     */
    public function import(string $path): array
    {
        // One camera per id: the newest observation wins, and a row we could
        // parse always beats one we could not.
        /** @var array<int, ParsedCamera> $best */
        $best = [];
        foreach ($this->parser->parse($path) as $row) {
            $current = $best[$row->sourceRef] ?? null;
            if ($current === null || $this->beats($row, $current)) {
                $best[$row->sourceRef] = $row;
            }
        }

        $counts = [
            'created' => 0, 'updated' => 0, 'skipped_modified' => 0,
            'unparsed' => 0, 'skipped_invalid' => $this->parser->invalidCount(),
        ];

        $existing = Camera::where('source', Camera::SOURCE_JULIEMAPS)->get()->keyBy('source_ref');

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
                'lat' => $row->lat,
                'lng' => $row->lng,
                'status' => $this->statuses->map($row->rawStatus),
                'raw_status' => $row->rawStatus,
                'mount' => $row->mount,
                'zone_code' => $row->zoneCode,
                'borough' => $row->borough,
                'bearing' => $row->bearing,
                'last_observed_at' => $row->observedAt,
                'raw_name' => $row->rawName,
            ];

            if ($camera) {
                $camera->fill($values);
                if ($camera->isDirty()) {
                    $camera->save();
                    $counts['updated']++;
                }
            } else {
                Camera::create($values + ['source' => Camera::SOURCE_JULIEMAPS, 'source_ref' => $ref]);
                $counts['created']++;
            }
        }

        return $counts;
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
