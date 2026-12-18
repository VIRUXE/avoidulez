<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubmitCameraTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = ['lat' => 51.5, 'lng' => -0.12, 'status' => 'live', 'note' => 'On the lights by the station'];

    public function test_guests_are_sent_to_sign_in(): void
    {
        $camera = Camera::factory()->create();

        $this->get(route('submissions.create'))->assertRedirect(route('sign-in'));
        $this->post(route('submissions.store'), self::NEW)->assertRedirect(route('sign-in'));
        $this->get(route('submissions.edit', $camera))->assertRedirect(route('sign-in'));
        $this->post(route('submissions.update', $camera), ['status' => 'destroyed'])->assertRedirect(route('sign-in'));
        $this->get(route('submissions.index'))->assertRedirect(route('sign-in'));
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_a_new_camera_report_is_stored_as_pending_and_changes_no_camera(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('submissions.store'), self::NEW + ['mount' => 'pole', 'bearing' => 270])
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHas('success');

        $s = CameraSubmission::sole();
        $this->assertSame($user->id, $s->user_id);
        $this->assertSame('new', $s->type);
        $this->assertNull($s->camera_id);
        $this->assertSame('pending', $s->state);
        $this->assertSame('On the lights by the station', $s->note);
        $this->assertEquals(['lat' => 51.5, 'lng' => -0.12, 'status' => 'live', 'mount' => 'pole', 'bearing' => 270], $s->proposed);
        $this->assertSame(0, Camera::count());
    }

    public function test_a_new_report_needs_position_and_status(): void
    {
        $this->actingAs(User::factory()->create())->post(route('submissions.store'), [])
            ->assertSessionHasErrors(['lat', 'lng', 'status']);
    }

    public function test_a_new_camera_cannot_be_reported_as_removed(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('submissions.store'), ['status' => 'removed'] + self::NEW)
            ->assertSessionHasErrors('status');
    }

    public function test_a_position_outside_the_covered_area_is_rejected(): void
    {
        $user = User::factory()->create();

        // Manchester.
        $this->actingAs($user)->post(route('submissions.store'), ['lat' => 53.48, 'lng' => -2.24] + self::NEW)
            ->assertSessionHasErrors('lat');
        $this->actingAs($user)->post(route('submissions.store'), ['lat' => 'abc'] + self::NEW)
            ->assertSessionHasErrors('lat');
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_note_and_bearing_limits(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('submissions.store'), ['note' => str_repeat('a', 1001)] + self::NEW)
            ->assertSessionHasErrors('note');
        $this->actingAs($user)->post(route('submissions.store'), ['bearing' => 360] + self::NEW)
            ->assertSessionHasErrors('bearing');
        $this->actingAs($user)->post(route('submissions.store'), ['note' => str_repeat('a', 1000)] + self::NEW)
            ->assertSessionHasNoErrors();
    }

    public function test_an_update_stores_only_what_changed(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.1, 'status' => CameraStatus::Live]);

        $this->actingAs(User::factory()->create())
            ->post(route('submissions.update', $camera), ['status' => 'destroyed', 'lat' => 51.5, 'lng' => -0.1, 'note' => 'Pole cut'])
            ->assertRedirect(route('submissions.index'));

        $s = CameraSubmission::sole();
        $this->assertSame('update', $s->type);
        $this->assertSame($camera->id, $s->camera_id);
        $this->assertEquals(['status' => 'destroyed'], $s->proposed);
        $this->assertSame(CameraStatus::Live, $camera->fresh()->status);
    }

    public function test_an_update_can_propose_removal_and_a_move(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.1]);

        $this->actingAs(User::factory()->create())
            ->post(route('submissions.update', $camera), ['status' => 'removed', 'lat' => 51.5004, 'lng' => -0.1])
            ->assertSessionHasNoErrors();

        $this->assertEquals(['status' => 'removed', 'lat' => 51.5004], CameraSubmission::sole()->proposed);
    }

    public function test_an_update_must_change_something(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.1, 'status' => CameraStatus::Live]);

        $this->actingAs(User::factory()->create())
            ->post(route('submissions.update', $camera), ['status' => 'live', 'lat' => 51.5, 'lng' => -0.1, 'note' => 'same'])
            ->assertSessionHasErrors('status');
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_a_removed_or_lez_camera_cannot_be_updated(): void
    {
        $user = User::factory()->create();
        $removed = Camera::factory()->create(['status' => CameraStatus::Removed]);
        $lez = Camera::factory()->create(['zone_code' => 'lez']);

        $this->actingAs($user)->get(route('submissions.edit', $removed))->assertNotFound();
        $this->actingAs($user)->post(route('submissions.update', $lez), ['status' => 'destroyed'])->assertNotFound();
    }

    public function test_a_banned_user_cannot_submit(): void
    {
        $user = User::factory()->banned()->create();
        $camera = Camera::factory()->create();

        $this->actingAs($user)->post(route('submissions.store'), self::NEW)->assertForbidden();
        $this->actingAs($user)->post(route('submissions.update', $camera), ['status' => 'destroyed'])->assertForbidden();
        $this->actingAs($user)->get(route('submissions.index'))->assertOk();
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_the_21st_submission_in_a_day_is_refused(): void
    {
        $user = User::factory()->create();
        CameraSubmission::factory()->count(19)->for($user)->create();
        CameraSubmission::factory()->for($user)->create(['created_at' => now()->subHours(25)]);
        CameraSubmission::factory()->create(); // someone else's

        $this->actingAs($user)->post(route('submissions.store'), self::NEW)->assertRedirect();
        $this->actingAs($user)->post(route('submissions.store'), self::NEW)->assertStatus(429);

        $this->assertSame(21, $user->submissions()->count());
    }

    public function test_my_submissions_lists_only_my_own(): void
    {
        $me = User::factory()->create();
        CameraSubmission::factory()->for($me)->create(['note' => 'mine-alpha']);
        CameraSubmission::factory()->for($me)->create(['note' => 'mine-rejected', 'state' => 'rejected', 'review_note' => 'Could not confirm it']);
        CameraSubmission::factory()->create(['note' => 'theirs-beta']);

        $this->actingAs($me)->get(route('submissions.index'))
            ->assertOk()
            ->assertSee('mine-alpha')
            ->assertSee('Could not confirm it')
            ->assertDontSee('theirs-beta');
    }
}
