<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\CameraSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Working through cameras whose record is old: look at each one, on the street
 * or in Street View, and say in one tap what state it is in. Every tap is an
 * ordinary update report and waits for an admin like any other.
 */
class RecheckController extends Controller
{
    public const PER_PAGE = 20;

    /** What the buttons say, by the status they report. */
    public const STATES = [
        'live' => 'Still there',
        'obscured' => 'Covered',
        'destroyed' => 'Destroyed',
        'removed' => 'Gone',
    ];

    public function index(Request $request): View
    {
        // Where Street View has a newer picture nobody has judged yet, a look is most likely to settle it.
        $cameras = $this->open($request)
            ->withExists(['streetViewCheck as newer_picture' => fn (Builder $q) => $q
                ->where('newer_image', true)
                ->where(fn (Builder $q) => $q->due()->orWhere('result', '!=', 'camera_seen'))])
            ->orderByDesc('newer_picture')
            ->orderByRaw('last_observed_at is null desc')
            ->orderBy('last_observed_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);

        return view('recheck', ['cameras' => $cameras, 'near' => false]);
    }

    /** The location comes in the request body so it stays out of addresses and logs. */
    public function near(Request $request): View
    {
        [$minLng, $minLat, $maxLng, $maxLat] = config('cameras.bbox');
        $here = $request->validate([
            'lat' => ['required', 'numeric', "between:{$minLat},{$maxLat}"],
            'lng' => ['required', 'numeric', "between:{$minLng},{$maxLng}"],
        ]);

        // Flat-earth distance is plenty to rank cameras within one city.
        $cameras = $this->open($request)
            ->orderByRaw('pow(lat - ?, 2) + pow((lng - ?) * ?, 2)', [
                (float) $here['lat'], (float) $here['lng'], cos(deg2rad((float) $here['lat'])),
            ])
            ->limit(self::PER_PAGE)
            ->get();

        return view('recheck', ['cameras' => $cameras, 'near' => true]);
    }

    public function store(Request $request, Camera $camera): RedirectResponse|JsonResponse
    {
        abort_unless(Camera::forPlanner()->whereKey($camera->id)->exists(), 404);

        $data = $request->validate(['state' => ['required', Rule::in(array_keys(self::STATES))]]);
        $seen = $this->seenDate($request, $camera);

        abort_if(
            $request->user()->hasReachedDailyLimit(),
            429,
            'You have sent '.CameraSubmission::DAILY_LIMIT.' reports in the last 24 hours. Try again tomorrow.',
        );

        // A working camera reported as still there changes nothing but the date it was last seen.
        $unchanged = $data['state'] === $camera->status->value;

        $request->user()->submissions()->create([
            'type' => CameraSubmission::TYPE_UPDATE,
            'camera_id' => $camera->id,
            'proposed' => $unchanged ? [] : ['status' => $data['state']],
            'observed_at' => $seen,
        ]);

        $message = "Thanks. Your report on camera #{$camera->id} will show on the map once it has been checked.";

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : back(fallback: route('recheck.index'))->with('success', $message);
    }

    /** Cameras on the public map that this person has no report waiting on. */
    private function open(Request $request): Builder
    {
        return Camera::forPlanner()->with('streetViewCheck')->whereDoesntHave('submissions', fn (Builder $q) => $q
            ->where('user_id', $request->user()->id)
            ->where('state', CameraSubmission::PENDING));
    }

    /**
     * The month of the picture the report is based on, or null when the camera
     * was seen in person today. A picture older than our record tells us nothing new.
     */
    private function seenDate(Request $request, Camera $camera): ?Carbon
    {
        $month = trim((string) $request->input('seen_month'));
        $year = trim((string) $request->input('seen_year'));
        if ($month === '' && $year === '') {
            return null;
        }

        $fail = fn (string $message) => throw ValidationException::withMessages(['seen' => $message]);

        if (! ctype_digit($month) || ! ctype_digit($year) || (int) $month < 1 || (int) $month > 12 || (int) $year < 2007) {
            $fail('Enter the image date as a month and a year, like 5 and 2025, or leave both empty.');
        }

        $seen = Carbon::create((int) $year, (int) $month, 1)->startOfDay();
        if ($seen->gt(now())) {
            $fail('The image date cannot be in the future.');
        }
        if ($camera->last_observed_at && $seen->lt($camera->last_observed_at->copy()->startOfMonth())) {
            $fail('That image is older than our record of this camera, from '.$camera->last_observed_at->format('F Y').'.');
        }

        return $seen;
    }
}
