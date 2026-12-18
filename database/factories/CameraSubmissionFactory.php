<?php

namespace Database\Factories;

use App\Models\CameraSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CameraSubmission> */
class CameraSubmissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => CameraSubmission::TYPE_NEW,
            'camera_id' => null,
            'proposed' => ['lat' => 51.5, 'lng' => -0.12, 'status' => 'live'],
            'note' => fake()->sentence(),
            'state' => CameraSubmission::PENDING,
        ];
    }
}
