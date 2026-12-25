<?php

namespace App\Services\Feeds;

use App\Enums\CameraStatus;
use Illuminate\Support\Carbon;

/** One camera a piece of feed text talks about. */
final class FeedMention
{
    public function __construct(
        /** The #number from the imported list, when the text gives one. */
        public readonly ?int $ref,
        public readonly ?float $lat,
        public readonly ?float $lng,
        public readonly ?CameraStatus $status,
        /** When the camera was seen, per the text; null leaves it to the post date. */
        public readonly ?Carbon $observedAt,
        /** A short slice of the original text, for the report note. */
        public readonly string $excerpt,
        /** Whether the text explicitly confirmed the camera was seen unchanged ("still there"). */
        public readonly bool $confirmedSeen = false,
    ) {
    }
}
