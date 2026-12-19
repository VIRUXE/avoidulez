<?php

namespace Tests\Unit;

use App\Enums\CameraStatus;
use App\Services\Cameras\StatusMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StatusMapperTest extends TestCase
{
    #[DataProvider('words')]
    public function test_maps(?string $raw, CameraStatus $want): void
    {
        $this->assertSame($want, (new StatusMapper)->map($raw));
    }

    public static function words(): array
    {
        return [
            [null, CameraStatus::Unknown], ['', CameraStatus::Unknown],
            ['LIVE', CameraStatus::Live], ['cleaned', CameraStatus::Live], ['Replaced', CameraStatus::Live],
            ['Working', CameraStatus::Live],
            ['Painted', CameraStatus::Obscured], ['stickered', CameraStatus::Obscured],
            ['polecut', CameraStatus::Destroyed], ['nocam', CameraStatus::Destroyed], ['Missing', CameraStatus::Destroyed],
            ['polecut/missing', CameraStatus::Destroyed], ['replaced/live', CameraStatus::Live],
            ['Missing VectorLEZ', CameraStatus::Destroyed], ['NOCAM Foamed', CameraStatus::Obscured],
            ['LIVE.', CameraStatus::Live], ['Paint', CameraStatus::Obscured], ['Sticker', CameraStatus::Obscured],
            ['BurntLens', CameraStatus::Destroyed], ['Removed', CameraStatus::Removed], ["'Blinded'", CameraStatus::Obscured],
            ['possiblecamera', CameraStatus::Unknown], ['greylez', CameraStatus::Unknown], ['zzz', CameraStatus::Unknown],
            ['NO CAMERA', CameraStatus::Destroyed], ['C0VERED', CameraStatus::Obscured],
            ['LIVE - ADDED', CameraStatus::Live], ['GAGGED AND BAGGED BURNT BOX', CameraStatus::Destroyed],
            ['Dead digital prison', CameraStatus::Destroyed], ['GREYLEZ-DEAD', CameraStatus::Destroyed],
            ['NEW CAMERA INSTALLED', CameraStatus::Live],
        ];
    }

    public function test_disabled_means_obscured_or_destroyed(): void
    {
        $this->assertTrue(CameraStatus::Obscured->isDisabled());
        $this->assertTrue(CameraStatus::Destroyed->isDisabled());
        $this->assertFalse(CameraStatus::Live->isDisabled());
        $this->assertFalse(CameraStatus::Unknown->isDisabled());
        $this->assertFalse(CameraStatus::Removed->isDisabled());
    }
}
