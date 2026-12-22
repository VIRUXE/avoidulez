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
        {action=status : status, lookup (free), images (uses the monthly allowance) or record}
        {file? : For record: a JSON file of camera ID => camera_seen, pole_cut, no_camera or unclear}
        {--limit= : How many cameras to do in this run}
        {--enlarged : For record: every picture was judged from its enlarged view}';

    protected $description = 'Find Street View links for cameras and record what they show';

    private const BATCH = 20;

    /** A dark camera on a dark wall is easily missed in a small picture, so these need the enlarged view. */
    private const NEEDS_ENLARGED = ['pole_cut', 'no_camera', 'unclear'];

    /** Look again after this long, as Google adds pictures and changes panorama IDs. */
    private const STALE_DAYS = 30;

    public function handle(PanoramaFinder $finder, StreetViewBudget $budget): int
    {
        $action = $this->argument('action');

        if (in_array($action, ['lookup', 'images'], true) && ! config('services.street_view.key')) {
            $this->error('Set GOOGLE_STREET_VIEW_KEY in .env first.');

            return self::FAILURE;
        }

        return match ($action) {
            'status' => $this->status($budget),
            'lookup' => $this->lookup($finder),
            'images' => $this->images($budget),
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
                StreetViewCheck::updateOrCreate(['camera_id' => $camera->id], [
                    'pano_id' => $pano['pano'] ?? null,
                    'heading' => $pano['heading'] ?? null,
                    'newer_image' => $pano && $pano['date'] > ($camera->last_observed_at?->format('Y-m') ?? ''),
                    'looked_up_at' => now(),
                ]);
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
            // Second looks first, then cameras whose state is not known at all.
            ->sortBy(fn (StreetViewCheck $check) => match (true) {
                in_array($check->result, ['no_camera', 'unclear'], true) => 0,
                $check->camera->status === CameraStatus::Unknown => 1,
                default => 2,
            })
            ->reject(fn (StreetViewCheck $check) => is_file($this->imagePath($check->camera_id)))
            ->take((int) ($this->option('limit') ?? 50));

        $saved = 0;
        foreach ($checks as $check) {
            if (! $budget->take()) {
                $this->warn('This month\'s image limit is used up. Run it again next month.');
                break;
            }

            // Never retried: each try may be billed.
            try {
                $response = Http::timeout(30)->get('https://maps.googleapis.com/maps/api/streetview', [
                    'size' => '640x640',
                    'pano' => $check->pano_id,
                    'heading' => $check->heading,
                    'fov' => 45,
                    'pitch' => 10,
                    'return_error_code' => 'true',
                    'key' => config('services.street_view.key'),
                ]);
            } catch (ConnectionException) {
                $this->error('Street View could not be reached. Run it again to carry on.');

                return self::FAILURE;
            }

            if ($response->status() === 404) {
                // The panorama ID has changed; the next lookup finds the new one.
                $check->update(['looked_up_at' => now()->subYear(), 'newer_image' => false]);

                continue;
            }
            if ($response->status() === 403) {
                $this->warn("Google refused (HTTP 403), most likely the project's daily limit. Saved {$saved}. Run it again tomorrow.");

                return self::FAILURE;
            }
            if (! $response->successful()) {
                $this->error("Street View answered HTTP {$response->status()}. Stopped.");

                return self::FAILURE;
            }

            File::put($this->imagePath($check->camera_id), $response->body());
            $this->enlarge($check->camera_id);
            $saved++;
        }

        $this->info("Saved {$saved} images in {$this->imageDir()}. {$budget->remaining()} left this month.");

        return self::SUCCESS;
    }

    private function record(): int
    {
        $results = json_decode((string) @file_get_contents((string) $this->argument('file')), true);
        $notes = [];
        foreach (is_array($results) ? $results : [] as $cameraId => $entry) {
            if (is_array($entry)) {
                $results[$cameraId] = $entry['result'] ?? '';
                $notes[$cameraId] = $entry['note'] ?? null;
            }
        }
        if (! is_array($results) || array_filter($results, fn ($r) => ! is_string($r) || ! isset(StreetViewCheck::RESULTS[$r]))
            || array_filter($notes, fn ($n) => $n !== null && (! is_string($n) || mb_strlen($n) > 255))) {
            $this->error('Give a JSON file of camera ID => result, or camera ID => {"result", "note"}. Results: '
                .implode(', ', array_keys(StreetViewCheck::RESULTS)).'. Notes are up to 255 characters.');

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
            $check->update(['result' => $result, 'checked_pano_id' => $check->pano_id, 'note' => $notes[$cameraId] ?? null, 'checked_at' => now()]);
            File::delete([$this->imagePath((int) $cameraId), $this->largePath((int) $cameraId)]);
            $recorded++;
        }
        $this->info("Recorded {$recorded} checks.");

        return self::SUCCESS;
    }

    /** The part a camera can be in, sky to street, at twice the size. */
    private function enlarge(int $cameraId): void
    {
        $image = @imagecreatefromstring(File::get($this->imagePath($cameraId)));
        if ($image === false) {
            $this->warn("The picture of camera #{$cameraId} could not be enlarged.");

            return;
        }

        File::ensureDirectoryExists($this->imageDir().'/large');
        $band = imagecrop($image, ['x' => 0, 'y' => 60, 'width' => imagesx($image), 'height' => min(480, imagesy($image) - 60)]);
        imagejpeg(imagescale($band, imagesx($band) * 2, -1, IMG_BICUBIC), $this->largePath($cameraId), 90);
    }

    private function largePath(int $cameraId): string
    {
        return $this->imageDir()."/large/{$cameraId}.jpg";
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
