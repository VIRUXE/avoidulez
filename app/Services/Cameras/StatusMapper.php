<?php

namespace App\Services\Cameras;

use App\Enums\CameraStatus;

class StatusMapper
{
    /**
     * Map the source's free-text status onto ours. The text may hold several
     * words ("polecut/missing", "Missing VectorLEZ"); the last recognised one wins.
     */
    public function map(?string $raw): CameraStatus
    {
        $map = config('cameras.status_map', []);
        // Words are compared without punctuation: "LIVE." and "'Blinded'" are plain words.
        $words = preg_split('/[\s\/+]+/', strtolower((string) $raw), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(fn (string $w) => preg_replace('/[^a-z0-9]/', '', $w), $words);

        foreach (array_reverse($words) as $word) {
            if (isset($map[$word])) {
                return CameraStatus::from($map[$word]);
            }
        }

        return CameraStatus::Unknown;
    }
}
