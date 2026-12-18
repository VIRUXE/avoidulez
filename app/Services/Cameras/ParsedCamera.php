<?php

namespace App\Services\Cameras;

use Carbon\CarbonImmutable;

final readonly class ParsedCamera
{
    public function __construct(
        public int $sourceRef,
        public float $lat,
        public float $lng,
        public string $rawName,
        public ?string $rawStatus = null,
        public ?string $mount = null,
        public ?string $zoneCode = null,
        public ?string $borough = null,
        public ?int $bearing = null,
        public ?CarbonImmutable $observedAt = null,
        /** False when the name did not match the expected pattern. */
        public bool $parsed = true,
    ) {}
}
