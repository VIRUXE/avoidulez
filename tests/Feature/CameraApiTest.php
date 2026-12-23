<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_documented_shape(): void
    {
        $camera = Camera::factory()->create([
            'lat' => 51.445418, 'lng' => -0.399838, 'status' => CameraStatus::Obscured,
            'raw_status' => 'Painted', 'source_ref' => 1, 'last_observed_at' => '2024-03-28 00:21:00',
        ]);

        $json = $this->getJson(route('api.cameras'))->assertOk()->json();

        $this->assertSame(['updated_at', 'cameras'], array_keys($json));
        $this->assertSame([[
            'id' => $camera->id,
            'lat' => 51.445418,
            'lng' => -0.399838,
            'status' => 'obscured',
            'raw_status' => 'Painted',
            'last_observed_at' => '2024-03-28T00:21:00Z',
            'changed_at' => null,
            'source_ref' => 1,
        ]], $json['cameras']);
    }

    public function test_removed_cameras_are_left_out_and_lez_cameras_are_included(): void
    {
        $kept = Camera::factory()->create();
        $noZone = Camera::factory()->create(['zone_code' => null, 'source' => 'community', 'source_ref' => null]);
        Camera::factory()->create(['status' => CameraStatus::Removed]);
        $lez = Camera::factory()->create(['zone_code' => 'lez']);

        $ids = collect($this->getJson(route('api.cameras'))->json('cameras'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$kept->id, $noZone->id, $lez->id], $ids);
    }

    public function test_updated_at_is_the_newest_camera_change(): void
    {
        Camera::factory()->create(['updated_at' => '2026-12-01 10:00:00']);
        Camera::factory()->create(['updated_at' => '2026-12-12 09:30:00']);

        $this->getJson(route('api.cameras'))->assertJsonPath('updated_at', '2026-12-12T09:30:00Z');
    }

    public function test_no_cameras_gives_an_empty_list(): void
    {
        $this->getJson(route('api.cameras'))->assertOk()->assertExactJson(['updated_at' => null, 'cameras' => []]);
    }

    public function test_unchanged_data_answers_304_to_a_matching_etag(): void
    {
        Camera::factory()->create();
        $etag = $this->getJson(route('api.cameras'))->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->getJson(route('api.cameras'), ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_etag_changes_when_a_camera_changes(): void
    {
        $camera = Camera::factory()->create();
        $before = $this->getJson(route('api.cameras'))->headers->get('ETag');
        $camera->update(['status' => CameraStatus::Destroyed]);

        $this->assertNotSame($before, $this->getJson(route('api.cameras'))->headers->get('ETag'));
    }

    public function test_it_says_when_this_site_last_changed_a_status(): void
    {
        [$corrected, $untouched] = Camera::factory()->count(2)->create(['status' => 'destroyed', 'bearing' => 1])->all();
        $by = \App\Models\User::factory()->admin()->create();
        $this->travelTo('2026-12-22 12:26:55');
        app(\App\Services\Cameras\CameraEditor::class)->update($corrected, ['status' => 'live'], $by);
        $this->travelTo('2026-12-23 09:00:00');
        app(\App\Services\Cameras\CameraEditor::class)->update($corrected, ['bearing' => 2], $by);

        $this->getJson(route('api.cameras'))
            ->assertJsonPath('cameras.0.changed_at', '2026-12-22T12:26:55Z')
            ->assertJsonPath('cameras.1.changed_at', null);
    }
}
