<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The best Street View panorama of a camera, and what was seen when it was last looked at. */
class StreetViewCheck extends Model
{
    /** What a check can find, and how pages say it. */
    public const RESULTS = [
        'camera_seen' => 'Camera visible',
        'pole_cut' => 'Pole cut down',
        'no_camera' => 'Pole without a camera',
        'unclear' => 'Could not tell',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'heading' => 'integer',
            'newer_image' => 'boolean',
            'looked_around' => 'boolean',
            'looked_up_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    /** A picture newer than our record that nobody has looked at yet. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNotNull('pano_id')->where('newer_image', true)
            ->where(fn (Builder $q) => $q->whereNull('checked_pano_id')->orWhereColumn('checked_pano_id', '!=', 'pano_id'));
    }

    /** The first view did not show a camera, and the other directions have not been looked at. */
    public function scopeToLookAround(Builder $query): Builder
    {
        return $query->whereIn('result', ['unclear', 'no_camera'])->where('looked_around', false)
            ->whereNotNull('pano_id')->whereColumn('checked_pano_id', 'pano_id');
    }

    public function resultLabel(): ?string
    {
        return self::RESULTS[$this->result] ?? null;
    }
}
