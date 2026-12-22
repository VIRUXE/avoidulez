<?php

namespace App\Services\StreetView;

use App\Models\Camera;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Finds the best panorama for each camera using only metadata requests, which
 * Google does not charge for. A picture taken about 15 metres away is wanted:
 * closer, and a small error in the camera's position points the view the wrong way.
 */
class PanoramaFinder
{
    private const URL = 'https://maps.googleapis.com/maps/api/streetview/metadata';

    private const METRES_PER_DEGREE = 111320;

    /**
     * @param  Collection<int, Camera>  $cameras
     * @return array<int, array{pano: string, date: string, heading: int}|null> by camera ID; null when there is no picture
     */
    public function find(Collection $cameras): array
    {
        $responses = Http::pool(function (Pool $pool) use ($cameras) {
            foreach ($cameras as $camera) {
                foreach ($this->pointsAround($camera) as $i => [$lat, $lng, $radius]) {
                    $pool->as("{$camera->id}:{$i}")->timeout(30)->retry(3, 500, throw: false)->get(self::URL, [
                        'location' => sprintf('%.6f,%.6f', $lat, $lng),
                        'radius' => $radius,
                        'source' => 'outdoor',
                        'key' => config('services.street_view.key'),
                    ]);
                }
            }
        });

        $found = [];
        foreach ($cameras as $camera) {
            $best = null;
            $answers = array_filter($this->pointsAround($camera), fn ($i) => ! $this->isBroken($responses["{$camera->id}:{$i}"]), ARRAY_FILTER_USE_KEY);
            if ($answers === []) {
                throw new RuntimeException("Street View answered UNKNOWN_ERROR for camera #{$camera->id}.");
            }
            foreach (array_keys($answers) as $i) {
                $candidate = $this->candidate($camera, $responses["{$camera->id}:{$i}"]);
                if ($candidate && (! $best || $candidate['rank'] > $best['rank'])) {
                    $best = $candidate;
                }
            }
            unset($best['rank']);
            $found[$camera->id] = $best;
        }

        return $found;
    }

    /** Eight points 16 metres out, then the camera itself as a fallback. */
    private function pointsAround(Camera $camera): array
    {
        $points = [];
        for ($bearing = 0; $bearing < 360; $bearing += 45) {
            $points[] = [
                $camera->lat + 16 * cos(deg2rad($bearing)) / self::METRES_PER_DEGREE,
                $camera->lng + 16 * sin(deg2rad($bearing)) / self::METRES_PER_DEGREE / cos(deg2rad($camera->lat)),
                12,
            ];
        }
        $points[] = [$camera->lat, $camera->lng, 40];

        return $points;
    }

    /** Some spots always answer UNKNOWN_ERROR. The points around them still work. */
    private function isBroken(mixed $response): bool
    {
        return $response instanceof Response && $response->json('status') === 'UNKNOWN_ERROR';
    }

    private function candidate(Camera $camera, mixed $response): ?array
    {
        if (! $response instanceof Response) {
            throw new RuntimeException('Street View could not be reached.');
        }

        $status = $response->json('status');
        if ($status === 'ZERO_RESULTS') {
            return null;
        }
        if ($status !== 'OK') {
            throw new RuntimeException('Street View answered '.($status ?? 'HTTP '.$response->status()).'.');
        }

        // Pictures uploaded by the public can be anything, so only Google's own count.
        $date = $response->json('date');
        if (! $date || ! str_contains((string) $response->json('copyright'), 'Google')) {
            return null;
        }

        $east = ($camera->lng - $response->json('location.lng')) * cos(deg2rad($camera->lat)) * self::METRES_PER_DEGREE;
        $north = ($camera->lat - $response->json('location.lat')) * self::METRES_PER_DEGREE;
        $distance = hypot($east, $north);

        return [
            'pano' => $response->json('pano_id'),
            'date' => $date,
            'heading' => ((int) round(rad2deg(atan2($east, $north))) + 360) % 360,
            // A usable distance matters most, then the year, then being near 15 metres.
            'rank' => [$distance >= 10 && $distance <= 26 ? 1 : 0, substr($date, 0, 4), -abs($distance - 15)],
        ];
    }
}
