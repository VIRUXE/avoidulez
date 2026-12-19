<?php

namespace App\Services\Cameras;

use App\Enums\CameraStatus;

class StatusMapper
{
    /**
     * Map the source's free-text status onto ours. The text may hold several
     * words ("polecut/missing", "Missing VectorLEZ"); the last recognised one
     * wins. Two neighbouring words can stand for one entry ("no camera" is
     * "nocamera"), and a zero typed for an O ("C0VERED") is read as the letter.
     */
    public function map(?string $raw): CameraStatus
    {
        $map = config('cameras.status_map', []);
        // Words are compared without punctuation: "LIVE." and "'Blinded'" are plain words.
        $words = preg_split('/[\s\/\-+]+/', strtolower((string) $raw), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(fn (string $w) => preg_replace('/[^a-z0-9]/', '', $w), $words);
        $words = array_values(array_filter($words, fn (string $w) => $w !== ''));

        // Every single word, plus each neighbouring pair read as one word.
        $candidates = $words;
        for ($i = 0; $i + 1 < count($words); $i++) {
            $candidates[] = $words[$i] . $words[$i + 1];
        }

        foreach (array_reverse($candidates) as $word) {
            foreach ([$word, strtr($word, ['0' => 'o', '1' => 'l'])] as $candidate) {
                if (isset($map[$candidate])) {
                    return CameraStatus::from($map[$candidate]);
                }
            }
        }

        return CameraStatus::Unknown;
    }
}
