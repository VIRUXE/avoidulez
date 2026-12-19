<?php

namespace App\Models;

use App\Enums\CameraStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /** Cameras the route planner knows about: not removed, and not LEZ-only. */
    public function scopeForPlanner(Builder $query): Builder
    {
        return $query
            ->where('status', '!=', CameraStatus::Removed->value)
            ->where(fn (Builder $q) => $q->whereNull('zone_code')->orWhere('zone_code', '!=', 'lez'));
    }

    /** Google Maps opened in Street View at the camera. A link only: nothing of Google's is shown on this site. */
    public function streetViewUrl(): string
    {
        return "https://www.google.com/maps/@?api=1&map_action=pano&viewpoint={$this->lat},{$this->lng}";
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
