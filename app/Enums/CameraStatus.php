<?php

namespace App\Enums;

enum CameraStatus: string
{
    case Live = 'live';
    case Unknown = 'unknown';
    case Obscured = 'obscured';
    case Destroyed = 'destroyed';
    case Removed = 'removed';

    /** Disabled cameras may be routed past, with a caution. */
    public function isDisabled(): bool
    {
        return $this === self::Obscured || $this === self::Destroyed;
    }

    public function label(): string
    {
        return match ($this) {
            self::Live => 'Live',
            self::Unknown => 'Unknown',
            self::Obscured => 'Obscured',
            self::Destroyed => 'Destroyed',
            self::Removed => 'Removed',
        };
    }
}
