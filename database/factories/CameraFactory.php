<?php

namespace Database\Factories;

use App\Enums\CameraStatus;
use App\Models\Camera;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Camera> */
class CameraFactory extends Factory
{
    public function definition(): array
    {
        return [
            'source' => Camera::SOURCE_JULIEMAPS,
            'source_ref' => fake()->unique()->numberBetween(1, 9_000_000),
            'lat' => fake()->randomFloat(6, 51.30, 51.68),
            'lng' => fake()->randomFloat(6, -0.50, 0.30),
            'status' => CameraStatus::Live,
            'raw_status' => 'LIVE',
            'mount' => 'traf',
            'zone_code' => 'exp',
            'borough' => 'CROYDON',
            'bearing' => 90,
            'last_observed_at' => '2024-03-28 00:21:00',
        ];
    }
}
