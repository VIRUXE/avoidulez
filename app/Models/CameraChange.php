<?php

namespace App\Models;

use App\Enums\CameraStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a camera's history: who changed what, and when. */
class CameraChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    /** What a visitor would notice: added, a new status, or moved. Not a corrected mount or bearing. */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('before')
            ->orWhereColumn('before->status', '!=', 'after->status')
            ->orWhereColumn('before->lat', '!=', 'after->lat')
            ->orWhereColumn('before->lng', '!=', 'after->lng'));
    }

    public function scopeAdded(Builder $query): Builder
    {
        return $query->whereNull('before');
    }

    public function scopeTakenOff(Builder $query): Builder
    {
        return $query->whereNotNull('before')
            ->where('after->status', CameraStatus::Removed->value)
            ->where('before->status', '!=', CameraStatus::Removed->value);
    }

    public function scopeStatusChanged(Builder $query): Builder
    {
        return $query->whereNotNull('before')
            ->where('after->status', '!=', CameraStatus::Removed->value)
            ->whereColumn('before->status', '!=', 'after->status');
    }

    /** The change in one everyday sentence. Never says who made it. */
    public function publicSummary(): string
    {
        $label = fn (?array $values) => CameraStatus::tryFrom($values['status'] ?? '')?->publicLabel() ?? 'Not confirmed';
        $now = $label($this->after);

        if ($this->before === null) {
            return "New on the map. {$now}.";
        }
        if (($this->before['status'] ?? null) === ($this->after['status'] ?? null)) {
            return 'Moved to the right place on the map.';
        }
        if ($this->after['status'] === CameraStatus::Removed->value) {
            return 'Taken off the map.';
        }

        return "Was: {$label($this->before)}. Now: {$now}.";
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(CameraSubmission::class);
    }
}
