<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\User;
use App\Services\Cameras\CameraEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_status_change_drops_the_old_imported_wording(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Destroyed, 'raw_status' => 'Polecut']);

        app(CameraEditor::class)->update($camera, ['status' => 'live'], User::factory()->admin()->create());

        $this->assertNull($camera->refresh()->raw_status);
        $this->assertSame(CameraStatus::Live, $camera->status);
    }

    public function test_an_admin_edit_that_leaves_the_status_alone_keeps_the_wording(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Destroyed, 'raw_status' => 'Polecut', 'mount' => 'traf']);

        app(CameraEditor::class)->update($camera, ['mount' => 'pole'], User::factory()->admin()->create());

        $this->assertSame('Polecut', $camera->refresh()->raw_status);
    }

    public function test_a_banned_admin_is_kept_out_of_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->admin()->banned()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();
    }
}
