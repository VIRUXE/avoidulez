<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\CameraSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function index(Request $request): View
    {
        return view('submissions.index', [
            'submissions' => $request->user()->submissions()->with('camera')->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('submissions.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(new: true));
        $this->enforceDailyLimit($request);

        $proposed = array_filter(
            [
                'lat' => (float) $data['lat'],
                'lng' => (float) $data['lng'],
                'status' => $data['status'],
                'mount' => $data['mount'] ?? null,
                'bearing' => isset($data['bearing']) ? (int) $data['bearing'] : null,
            ],
            fn ($value) => $value !== null,
        );

        $request->user()->submissions()->create([
            'type' => CameraSubmission::TYPE_NEW,
            'proposed' => $proposed,
            'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('submissions.index')
            ->with('success', 'Thanks. Your report will show on the map once it has been checked.');
    }

    public function edit(Camera $camera): View
    {
        $this->abortUnlessOpen($camera);

        return view('submissions.update', ['camera' => $camera]);
    }

    public function update(Request $request, Camera $camera): RedirectResponse
    {
        $this->abortUnlessOpen($camera);
        $data = $request->validate($this->rules(new: false));

        // Keep only what differs from the camera as it stands.
        $proposed = [];
        if (isset($data['status']) && $data['status'] !== $camera->status->value) {
            $proposed['status'] = $data['status'];
        }
        foreach (['lat', 'lng'] as $axis) {
            if (isset($data[$axis]) && abs((float) $data[$axis] - $camera->{$axis}) > 0.0000005) {
                $proposed[$axis] = (float) $data[$axis];
            }
        }
        if (isset($data['mount']) && $data['mount'] !== $camera->mount) {
            $proposed['mount'] = $data['mount'];
        }
        if (isset($data['bearing']) && (int) $data['bearing'] !== $camera->bearing) {
            $proposed['bearing'] = (int) $data['bearing'];
        }

        if ($proposed === []) {
            throw ValidationException::withMessages(['status' => 'Change the status or the position before sending.']);
        }
        $this->enforceDailyLimit($request);

        $request->user()->submissions()->create([
            'type' => CameraSubmission::TYPE_UPDATE,
            'camera_id' => $camera->id,
            'proposed' => $proposed,
            'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('submissions.index')
            ->with('success', 'Thanks. Your update will show on the map once it has been checked.');
    }

    private function rules(bool $new): array
    {
        [$minLng, $minLat, $maxLng, $maxLat] = config('cameras.bbox');
        $presence = $new ? 'required' : 'nullable';
        $statuses = $new ? ['live', 'obscured', 'destroyed'] : ['live', 'obscured', 'destroyed', 'removed'];

        return [
            'lat' => [$presence, 'numeric', "between:{$minLat},{$maxLat}"],
            'lng' => [$presence, 'numeric', "between:{$minLng},{$maxLng}"],
            'status' => [$presence, Rule::in($statuses)],
            'mount' => ['nullable', Rule::in(['traf', 'pole', 'high', 'other'])],
            'bearing' => ['nullable', 'integer', 'between:0,359'],
            'note' => ['nullable', 'string', 'max:'.CameraSubmission::NOTE_MAX],
        ];
    }

    private function enforceDailyLimit(Request $request): void
    {
        $recent = $request->user()->submissions()->where('created_at', '>', now()->subDay())->count();

        abort_if(
            $recent >= CameraSubmission::DAILY_LIMIT,
            429,
            'You have sent '.CameraSubmission::DAILY_LIMIT.' reports in the last 24 hours. Try again tomorrow.',
        );
    }

    /** Removed and LEZ-only cameras are not part of the public map. */
    private function abortUnlessOpen(Camera $camera): void
    {
        abort_unless(Camera::forPlanner()->whereKey($camera->id)->exists(), 404);
    }
}
