<?php

namespace App\Console\Commands;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\StreetViewCheck;
use App\Services\StreetView\PanoramaFinder;
use App\Services\StreetView\StreetViewBudget;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Checks cameras against Street View a batch at a time. All progress is in the
 * database, so a run can stop anywhere and the next one carries on.
 */
class StreetView extends Command
{
    protected $signature = 'cameras:street-view
        {action=status : status, lookup (free), images or around (both use the monthly allowance), or record}
        {file? : For record: a JSON file of camera ID => camera_seen, pole_cut, no_camera or unclear}
        {--limit= : How many cameras to do in this run}
        {--enlarged : For record: every picture was judged from its enlarged view}
        {--around : For record: the pictures from "around" were judged too}';

    protected $description = 'Find Street View links for cameras and record what they show';

    private const BATCH = 20;

    /** A dark camera on a dark wall is easily missed in a small picture, so these need the enlarged view. */
    private const NEEDS_ENLARGED = ['pole_cut', 'no_camera', 'unclear'];

    /** The rest of the full circle, in degrees from the first view. Each picture is 45 degrees wide. */
    private const TURNS = [-135, -90, -45, 45, 90, 135, 180];

    /** Look again after this long, as Google adds pictures and changes panorama IDs. */
    private const STALE_DAYS = 30;

    public function handle(PanoramaFinder $finder, StreetViewBudget $budget): int
    {
        $action = $this->argument('action');

        if (in_array($action, ['lookup', 'images', 'around'], true) && ! config('services.street_view.key')) {
            $this->error('Set GOOGLE_STREET_VIEW_KEY in .env first.');

            return self::FAILURE;
        }

        return match ($action) {
            'status' => $this->status($budget),
            'lookup' => $this->lookup($finder),
            'images' => $this->images($budget),
            'around' => $this->around($budget),
            'record' => $this->record(),
            default => $this->fail("Unknown action: {$action}"),
        };
    }

    private function status(StreetViewBudget $budget): int
    {
        $checks = StreetViewCheck::query();
        $this->line('Cameras on the map: '.Camera::forPlanner()->count());
        $this->line('Looked up: '.(clone $checks)->count());
        $this->line('With a picture newer than our record: '.(clone $checks)->where('newer_image', true)->count());
        $this->line('Still to look at: '.StreetViewCheck::due()->whereHas('camera', fn ($q) => $q->forPlanner())->count());
        $this->line('Still to look around: '.StreetViewCheck::toLookAround()->whereHas('camera', fn ($q) => $q->forPlanner())->count());
        foreach (StreetViewCheck::RESULTS as $result => $label) {
            $this->line("{$label}: ".(clone $checks)->where('result', $result)->count());
        }
        $this->line("Images used in {$budget->month()}: {$budget->used()}, {$budget->remaining()} left");

        return self::SUCCESS;
    }

    private function lookup(PanoramaFinder $finder): int
    {
        $ids = Camera::forPlanner()
            ->whereDoesntHave('streetViewCheck', fn ($q) => $q->where('looked_up_at', '>', now()->subDays(self::STALE_DAYS)))
            ->orderBy('id')
            ->when($this->option('limit'), fn ($q, $limit) => $q->limit((int) $limit))
            ->pluck('id');

        $done = 0;
        foreach ($ids->chunk(self::BATCH) as $chunk) {
            $cameras = Camera::findMany($chunk);
            try {
                // Lookups are free, so passing trouble on Google's side is worth waiting out.
                $found = retry(
                    [1000, 3000, 10000],
                    fn () => $finder->find($cameras),
                    when: fn ($e) => $e instanceof RuntimeException
                        && preg_match('/UNKNOWN_ERROR|OVER_QUERY_LIMIT|HTTP 5|reached/', $e->getMessage()) === 1,
                );
            } catch (RuntimeException $e) {
                $this->error("Stopped after {$done}: {$e->getMessage()} Run it again to carry on.");

                return self::FAILURE;
            }

            foreach ($cameras as $camera) {
                $pano = $found[$camera->id];
                $check = StreetViewCheck::firstOrNew(['camera_id' => $camera->id]);
                // A recorded view may have been turned towards the camera; keep it while the panorama is the same.
                $keep = $pano && $check->result && $check->pano_id === $pano['pano'];
                $check->fill([
                    'pano_id' => $pano['pano'] ?? null,
                    'heading' => $keep ? $check->heading : ($pano['heading'] ?? null),
                    'newer_image' => $pano && $pano['date'] > ($camera->last_observed_at?->format('Y-m') ?? ''),
                    'looked_up_at' => now(),
                ])->save();
                $done++;
            }
        }

        $this->info("Looked up {$done} cameras.");

        return self::SUCCESS;
    }

    /** Fetch pictures to look at now. They are working files: "record" deletes them. */
    private function images(StreetViewBudget $budget): int
    {
        File::ensureDirectoryExists($this->imageDir());

        $checks = StreetViewCheck::query()
            ->due()
            ->whereHas('camera', fn ($q) => $q->forPlanner())
            ->with('camera:id,status')
            ->orderBy('camera_id')
            ->get()
            // Second looks first, then the states a newer picture is most useful against.
            ->sortBy(fn (StreetViewCheck $check) => in_array($check->result, ['no_camera', 'unclear'], true) ? 0 : $this->priority($check))
            ->reject(fn (StreetViewCheck $check) => is_file($this->imagePath($check->camera_id)))
            ->take((int) ($this->option('limit') ?? 50));

        $saved = 0;
        foreach ($checks as $check) {
            if (! $budget->take()) {
                $this->warn('This month\'s image limit is used up. Run it again next month.');
                break;
            }

            $status = $this->fetch($check, $check->heading, $this->imagePath($check->camera_id));
            if ($status === 404) {
                continue;
            }
            if ($status !== 200) {
                return self::FAILURE;
            }
            $this->enlarge($this->imagePath($check->camera_id), $this->largePath($check->camera_id));
            $saved++;
        }

        $this->info("Saved {$saved} images in {$this->imageDir()}. {$budget->remaining()} left this month.");

        return self::SUCCESS;
    }

    /** A newer picture can contradict a known state, so those come before unknown ones. */
    private function priority(StreetViewCheck $check): int
    {
        return match ($check->camera->status) {
            CameraStatus::Destroyed => 1,
            CameraStatus::Obscured => 2,
            CameraStatus::Unknown => 4,
            default => 3,
        };
    }

    /** Look the other ways at cameras the first view could not settle. */
    private function around(StreetViewBudget $budget): int
    {
        File::ensureDirectoryExists($this->imageDir().'/around');

        $checks = StreetViewCheck::toLookAround()
            ->whereHas('camera', fn ($q) => $q->forPlanner())
            ->with('camera:id,status')
            ->orderBy('camera_id')
            ->get()
            ->sortBy(fn (StreetViewCheck $check) => $this->priority($check))
            ->reject(fn (StreetViewCheck $check) => collect(self::TURNS)->every(fn ($turn) => is_file($this->aroundPath($check->camera_id, $turn))))
            ->take((int) ($this->option('limit') ?? 25));

        $saved = 0;
        foreach ($checks as $check) {
            foreach (self::TURNS as $turn) {
                $path = $this->aroundPath($check->camera_id, $turn);
                if (is_file($path)) {
                    continue;
                }
                if (! $budget->take()) {
                    $this->warn('This month\'s image limit is used up. Run it again next month.');
                    break 2;
                }
                $status = $this->fetch($check, ($check->heading + $turn + 360) % 360, $path);
                if ($status === 404) {
                    break;
                }
                if ($status !== 200) {
                    return self::FAILURE;
                }
                $this->enlarge($path, $path);
                $saved++;
            }
        }

        $this->info("Saved {$saved} images in {$this->imageDir()}/around. {$budget->remaining()} left this month.");

        return self::SUCCESS;
    }

    /** One billable picture, saved to $path. Returns the HTTP status, 0 if Google could not be reached. */
    private function fetch(StreetViewCheck $check, int $heading, string $path): int
    {
        // Never retried: each try may be billed.
        try {
            $response = Http::timeout(30)->get('https://maps.googleapis.com/maps/api/streetview', [
                'size' => '640x640',
                'pano' => $check->pano_id,
                'heading' => $heading,
                'fov' => 45,
                'pitch' => 10,
                'return_error_code' => 'true',
                'key' => config('services.street_view.key'),
            ]);
        } catch (ConnectionException) {
            $this->error('Street View could not be reached. Run it again to carry on.');

            return 0;
        }

        if ($response->status() === 404) {
            // The panorama ID has changed; the next lookup finds the new one.
            $check->update(['looked_up_at' => now()->subYear(), 'newer_image' => false]);
        } elseif ($response->status() === 403) {
            $this->warn('Google refused (HTTP 403), most likely the project\'s daily limit. Run it again tomorrow.');
        } elseif ($response->status() !== 200) {
            $this->error("Street View answered HTTP {$response->status()}. Stopped.");
        } else {
            File::put($path, $response->body());
        }

        return $response->status();
    }

    private function record(): int
    {
        $results = json_decode((string) @file_get_contents((string) $this->argument('file')), true);
        $notes = $turns = [];
        foreach (is_array($results) ? $results : [] as $cameraId => $entry) {
            if (is_array($entry)) {
                $results[$cameraId] = $entry['result'] ?? '';
                $notes[$cameraId] = $entry['note'] ?? null;
                $turns[$cameraId] = $entry['turn'] ?? 0;
            }
        }
        if (! is_array($results) || array_filter($results, fn ($r) => ! is_string($r) || ! isset(StreetViewCheck::RESULTS[$r]))
            || array_filter($notes, fn ($n) => $n !== null && (! is_string($n) || mb_strlen($n) > 255))
            || array_diff($turns, [0, ...self::TURNS])) {
            $this->error('Give a JSON file of camera ID => result, or camera ID => {"result", "note", "turn"}. Results: '
                .implode(', ', array_keys(StreetViewCheck::RESULTS)).'. Notes are up to 255 characters. Turns are '.implode(', ', self::TURNS).'.');

            return self::FAILURE;
        }

        $bare = array_keys(array_filter($results, fn ($result, $id) => $result !== 'unclear' && blank($notes[$id] ?? null), ARRAY_FILTER_USE_BOTH));
        if ($bare) {
            $this->error('Nothing recorded. Add a note on where to look for cameras '.implode(', ', $bare).'.');

            return self::FAILURE;
        }

        $small = array_keys(array_intersect($results, self::NEEDS_ENLARGED));
        if ($small && ! $this->option('enlarged')) {
            $this->error('Nothing recorded. Look at the enlarged views in '.$this->imageDir().'/large of cameras '
                .implode(', ', $small).', then record again with --enlarged.');

            return self::FAILURE;
        }

        $recorded = 0;
        foreach ($results as $cameraId => $result) {
            $check = StreetViewCheck::where('camera_id', $cameraId)->first();
            if (! $check) {
                $this->warn("Camera #{$cameraId} has not been looked up; skipped.");

                continue;
            }
            $check->update([
                'result' => $result,
                'checked_pano_id' => $check->pano_id,
                // Links and the admin viewer then open facing the camera.
                'heading' => $check->heading === null ? null : ($check->heading + ($turns[$cameraId] ?? 0) + 360) % 360,
                'note' => $notes[$cameraId] ?? null,
                'looked_around' => (bool) $this->option('around'),
                'checked_at' => now(),
            ]);
            File::delete([
                $this->imagePath((int) $cameraId), $this->largePath((int) $cameraId),
                ...array_map(fn ($turn) => $this->aroundPath((int) $cameraId, $turn), self::TURNS),
            ]);
            $recorded++;
        }
        $this->info("Recorded {$recorded} checks.");

        return self::SUCCESS;
    }

    /** The part a camera can be in, sky to street, at twice the size. */
    private function enlarge(string $from, string $to): void
    {
        $image = @imagecreatefromstring(File::get($from));
        if ($image === false) {
            $this->warn("The picture {$from} could not be enlarged.");

            return;
        }

        File::ensureDirectoryExists(dirname($to));
        $band = imagecrop($image, ['x' => 0, 'y' => 60, 'width' => imagesx($image), 'height' => min(480, imagesy($image) - 60)]);
        imagejpeg(imagescale($band, imagesx($band) * 2, -1, IMG_BICUBIC), $to, 90);
    }

    private function largePath(int $cameraId): string
    {
        return $this->imageDir()."/large/{$cameraId}.jpg";
    }

    private function aroundPath(int $cameraId, int $turn): string
    {
        return $this->imageDir()."/around/{$cameraId}_{$turn}.jpg";
    }

    private function imageDir(): string
    {
        return storage_path('app/private/street-view');
    }

    private function imagePath(int $cameraId): string
    {
        return $this->imageDir()."/{$cameraId}.jpg";
    }
}
