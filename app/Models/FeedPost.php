<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A post the scanner read in a camera feed. */
class FeedPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'last_scanned_at' => 'datetime',
            'parsed_at' => 'datetime',
            'photos' => 'array',
        ];
    }

    public function comments(): HasMany
    {
        return $this->hasMany(FeedComment::class);
    }
}
