<?php

namespace App\Models;

use App\Enums\CameraStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Camera extends Model
{
    use HasFactory;

    public const SOURCE_JULIEMAPS = 'juliemaps';

    public const SOURCE_COMMUNITY = 'community';

    /** Fields a submission or an admin may change, and that history records. */
    public const EDITABLE = ['lat', 'lng', 'status', 'mount', 'bearing'];

    protected $guarded = [];

    protected $attributes = ['locally_modified' => false];

    protected function casts(): array
    {
        return [
            'status' => CameraStatus::class,
            'lat' => 'float',
            'lng' => 'float',
            'bearing' => 'integer',
            'source_ref' => 'integer',
            'last_observed_at' => 'datetime',
            'locally_modified' => 'boolean',
        ];
    }

    public function history(): HasMany
    {
        return $this->hasMany(CameraChange::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CameraSubmission::class);
    }

    public function streetViewCheck(): HasOne
    {
        return $this->hasOne(StreetViewCheck::class);
    }

    /** Cameras the route planner knows about: every one that is not removed, LEZ cameras included. */
    public function scopeForPlanner(Builder $query): Builder
    {
        return $query->where('status', '!=', CameraStatus::Removed->value);
    }

    /** Google Maps opened in Street View at the camera. The public site only links to it. */
    public function streetViewUrl(): string
    {
        $url = "https://www.google.com/maps/@?api=1&map_action=pano&viewpoint={$this->lat},{$this->lng}";
        $check = $this->streetViewCheck;

        // Google falls back to the viewpoint if the panorama is gone.
        return $check?->pano_id
            ? $url.'&pano='.rawurlencode($check->pano_id)."&heading={$check->heading}"
            : $url;
    }

    /** What Street View last told us about this camera, in a sentence or two. Always worked out, so it is never out of date. */
    public function streetViewState(): string
    {
        $check = $this->streetViewCheck;
        if (! $check?->result) {
            return $check?->pano_id && $check->newer_image
                ? 'Not looked at yet. Street View has a picture newer than our record.'
                : 'Not looked at. Street View has no picture newer than our record.';
        }

        $gone = in_array($this->status, [CameraStatus::Destroyed, CameraStatus::Removed], true);
        $state = match ($check->result) {
            'camera_seen' => 'A camera is there.'.($gone ? " Our map says {$this->status->label()}, so this needs a decision." : ''),
            'pole_cut' => 'The pole has been cut down.'.($gone ? '' : " Our map still says {$this->status->label()}."),
            'no_camera' => 'The pole is there without a camera.'.($gone ? '' : " Our map still says {$this->status->label()}."),
            default => $check->looked_around
                ? 'Looked all the way round and could not confirm a camera.'
                : 'No camera confirmed in the first view. The other directions are still to be looked at.',
        };

        return $check->note ? $state.' '.Str::ucfirst($check->note).'.' : $state;
    }

    /** The same view in Google's free embedded viewer, for the admin panel. Null without a key. */
    public function streetViewEmbedUrl(): ?string
    {
        if (! $key = config('services.street_view.embed_key')) {
            return null;
        }
        $check = $this->streetViewCheck;

        // The angle and zoom of the pictures that were judged.
        return 'https://www.google.com/maps/embed/v1/streetview?'.http_build_query(array_filter([
            'key' => $key,
            'pano' => $check?->pano_id,
            'location' => "{$this->lat},{$this->lng}",
            'heading' => $check?->pano_id ? $check->heading : null,
            'pitch' => 10,
            'fov' => 45,
        ], fn ($value) => $value !== null));
    }

    /**
     * raw_status is the wording from the imported list ("Polecut", "LIVE").
     * Once the status is changed here it no longer describes the camera.
     */
    public function forgetImportedWordingIfStatusChanged(): void
    {
        if ($this->exists && $this->isDirty('status')) {
            $this->raw_status = null;
        }
    }

    /** The values history compares, as plain scalars. */
    public function editableSnapshot(): array
    {
        return [
            'lat' => $this->lat,
            'lng' => $this->lng,
            'status' => $this->status?->value,
            'mount' => $this->mount,
            'bearing' => $this->bearing,
        ];
    }
}
