<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraSubmission extends Model
{
    use HasFactory;

    public const TYPE_NEW = 'new';

    public const TYPE_UPDATE = 'update';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const DAILY_LIMIT = 20;

    public const NOTE_MAX = 1000;

    protected $guarded = [];

    protected $attributes = ['state' => self::PENDING];

    protected function casts(): array
    {
        return ['proposed' => 'array', 'origin' => 'array', 'reviewed_at' => 'datetime', 'observed_at' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->state === self::PENDING;
    }
}
