<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\User;
use App\Services\Submissions\SubmissionReviewer;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ReviewSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function reviewer(): SubmissionReviewer
    {
        return app(SubmissionReviewer::class);
    }

    public function test_approving_a_new_report_creates_a_community_camera(): void
    {
        $admin = User::factory()->admin()->create();
        $s = CameraSubmission::factory()->create([
            'type' => 'new', 'proposed' => ['lat' => 51.5, 'lng' => -0.12, 'status' => 'live', 'mount' => 'pole', 'bearing' => 270],
        ]);

        $camera = $this->reviewer()->approve($s, $admin, 'Thanks');

        $this->assertSame('community', $camera->source);
        $this->assertNull($camera->source_ref);
        $this->assertTrue($camera->locally_modified);
        $this->assertSame(CameraStatus::Live, $camera->status);
        $this->assertSame(51.5, $camera->lat);
        $this->assertSame(270, $camera->bearing);
        $this->assertNotNull($camera->last_observed_at);

        $s->refresh();
        $this->assertSame('approved', $s->state);
        $this->assertSame($camera->id, $s->camera_id);
        $this->assertSame($admin->id, $s->reviewed_by);
        $this->assertNotNull($s->reviewed_at);
        $this->assertSame('Thanks', $s->review_note);

        $change = CameraChange::sole();
        $this->assertSame($camera->id, $change->camera_id);
        $this->assertSame($s->user_id, $change->user_id);
        $this->assertSame($s->id, $change->submission_id);
        $this->assertNull($change->before);
        $this->assertSame('live', $change->after['status']);
    }

    public function test_approving_an_update_changes_only_the_proposed_fields(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live, 'lat' => 51.5, 'lng' => -0.1, 'mount' => 'traf']);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'destroyed']]);

        $this->reviewer()->approve($s, User::factory()->admin()->create());

        $camera->refresh();
        $this->assertSame(CameraStatus::Destroyed, $camera->status);
        $this->assertSame(51.5, $camera->lat);
        $this->assertSame('traf', $camera->mount);
        $this->assertTrue($camera->locally_modified);

        $change = CameraChange::sole();
        $this->assertSame('live', $change->before['status']);
        $this->assertSame('destroyed', $change->after['status']);
    }

    public function test_rejecting_keeps_the_camera_and_stores_the_note(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'destroyed']]);
        $admin = User::factory()->admin()->create();

        $this->reviewer()->reject($s, $admin, 'Still there on Tuesday');

        $this->assertSame('rejected', $s->fresh()->state);
        $this->assertSame('Still there on Tuesday', $s->fresh()->review_note);
        $this->assertSame($admin->id, $s->fresh()->reviewed_by);
        $this->assertSame(CameraStatus::Live, $camera->fresh()->status);
        $this->assertSame(0, CameraChange::count());
    }

    public function test_a_submission_cannot_be_reviewed_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $approved = CameraSubmission::factory()->create();
        $this->reviewer()->approve($approved, $admin);
        $rejected = CameraSubmission::factory()->create();
        $this->reviewer()->reject($rejected, $admin, 'no');

        foreach ([$approved, $rejected] as $s) {
            foreach (['approve', 'reject'] as $action) {
                try {
                    $action === 'approve' ? $this->reviewer()->approve($s, $admin) : $this->reviewer()->reject($s, $admin, 'again');
                    $this->fail("{$action} on a reviewed submission should throw");
                } catch (DomainException $e) {
                    $this->assertStringContainsString('already been reviewed', $e->getMessage());
                }
            }
        }
        $this->assertSame(1, Camera::count());
        $this->assertSame(1, CameraChange::count());
    }

    public function test_a_stale_copy_of_a_reviewed_submission_is_refused(): void
    {
        $admin = User::factory()->admin()->create();
        $s = CameraSubmission::factory()->create();
        $stale = CameraSubmission::find($s->id);
        $this->reviewer()->approve($s, $admin);

        $this->expectException(DomainException::class);
        $this->reviewer()->approve($stale, $admin);
    }

    public function test_an_update_for_a_removed_camera_cannot_be_approved_but_can_be_rejected(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Removed]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'live']]);
        $admin = User::factory()->admin()->create();

        try {
            $this->reviewer()->approve($s, $admin);
            $this->fail('should throw');
        } catch (DomainException $e) {
            $this->assertStringContainsString('removed', $e->getMessage());
        }
        $this->assertSame('pending', $s->fresh()->state);

        $this->reviewer()->reject($s, $admin, 'Camera was removed');
        $this->assertSame('rejected', $s->fresh()->state);
    }

    public function test_only_admins_can_review(): void
    {
        $this->expectException(DomainException::class);
        $this->reviewer()->approve(CameraSubmission::factory()->create(), User::factory()->create());
    }

    public function test_rejecting_needs_a_note(): void
    {
        $this->expectException(DomainException::class);
        $this->reviewer()->reject(CameraSubmission::factory()->create(), User::factory()->admin()->create(), '  ');
    }

    public function test_approval_is_all_or_nothing(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'destroyed']]);
        CameraChange::creating(fn () => throw new RuntimeException('disk full'));

        try {
            $this->reviewer()->approve($s, User::factory()->admin()->create());
            $this->fail('should throw');
        } catch (RuntimeException) {
        }

        $this->assertSame(CameraStatus::Live, $camera->fresh()->status);
        $this->assertSame('pending', $s->fresh()->state);
    }

    public function test_an_approved_status_change_drops_the_old_imported_wording(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live, 'raw_status' => 'LIVE']);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'destroyed']]);

        $this->reviewer()->approve($s, User::factory()->admin()->create());

        $this->assertNull($camera->refresh()->raw_status);
    }

    public function test_an_approved_change_that_leaves_the_status_alone_keeps_the_wording(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Obscured, 'raw_status' => 'Painted', 'mount' => 'traf']);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['mount' => 'pole']]);

        $this->reviewer()->approve($s, User::factory()->admin()->create());

        $this->assertSame('Painted', $camera->refresh()->raw_status);
    }

    public function test_approving_an_old_report_does_not_move_the_last_seen_date_backwards(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live, 'last_observed_at' => now()->subDay()]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['mount' => 'pole']]);
        $s->forceFill(['created_at' => now()->subMonth()])->save();

        $this->reviewer()->approve($s->fresh(), User::factory()->admin()->create());

        $this->assertTrue($camera->refresh()->last_observed_at->gt(now()->subDays(2)));
    }
}
