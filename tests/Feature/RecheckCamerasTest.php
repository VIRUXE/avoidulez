<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraSubmission;
use App\Models\User;
use App\Services\Submissions\SubmissionReviewer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecheckCamerasTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_sign_in(): void
    {
        $camera = Camera::factory()->create();

        $this->get(route('recheck.index'))->assertRedirect(route('sign-in'));
        $this->post(route('recheck.near'), ['lat' => 51.5, 'lng' => -0.12])->assertRedirect(route('sign-in'));
        $this->post(route('recheck.store', $camera), ['state' => 'destroyed'])->assertRedirect(route('sign-in'));
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_the_menu_links_to_the_page(): void
    {
        $this->get(route('planner'))->assertSee(route('recheck.index'), false)->assertSee('Re-check cameras');
    }

    public function test_a_camera_links_to_street_view_at_its_position(): void
    {
        $camera = Camera::factory()->make(['lat' => 51.501234, 'lng' => -0.125]);

        $this->assertSame(
            'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=51.501234,-0.125',
            $camera->streetViewUrl(),
        );
    }

    public function test_the_update_form_links_to_street_view(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12]);

        $this->actingAs(User::factory()->create())->get(route('submissions.edit', $camera))
            ->assertSee('map_action=pano&amp;viewpoint=51.5,-0.12', false)
            ->assertSee('See the street on Google');
    }

    public function test_the_list_starts_with_the_cameras_seen_longest_ago(): void
    {
        $newer = Camera::factory()->create(['last_observed_at' => '2024-06-01']);
        $older = Camera::factory()->create(['last_observed_at' => '2023-09-01', 'lat' => 51.5, 'lng' => -0.12]);
        $never = Camera::factory()->create(['last_observed_at' => null]);
        $removed = Camera::factory()->create(['status' => CameraStatus::Removed, 'last_observed_at' => '2023-01-01']);
        $lez = Camera::factory()->create(['zone_code' => 'lez', 'last_observed_at' => '2023-01-01']);

        $this->actingAs(User::factory()->create())->get(route('recheck.index'))
            ->assertOk()
            ->assertSeeInOrder(["Camera #{$never->id}", "Camera #{$older->id}", "Camera #{$newer->id}"])
            ->assertDontSee("Camera #{$removed->id}")
            ->assertSee("Camera #{$lez->id}")
            ->assertSee('map_action=pano&amp;viewpoint=51.5,-0.12', false)
            ->assertSee('1 September 2023');
    }

    public function test_one_tap_sends_a_pending_report_and_changes_no_camera(): void
    {
        $user = User::factory()->create();
        $camera = Camera::factory()->create(['status' => CameraStatus::Live]);

        $this->actingAs($user)->post(route('recheck.store', $camera), ['state' => 'destroyed'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $s = CameraSubmission::sole();
        $this->assertSame([$user->id, 'update', $camera->id, 'pending'], [$s->user_id, $s->type, $s->camera_id, $s->state]);
        $this->assertSame(['status' => 'destroyed'], $s->proposed);
        $this->assertNull($s->observed_at);
        $this->assertSame(CameraStatus::Live, $camera->refresh()->status);
    }

    public function test_still_there_on_a_working_camera_is_a_sighting_with_nothing_to_change(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Live]);

        $this->actingAs(User::factory()->create())->post(route('recheck.store', $camera), ['state' => 'live'])->assertRedirect();

        $this->assertSame([], CameraSubmission::sole()->proposed);
    }

    public function test_still_there_on_a_camera_of_unknown_state_proposes_working(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Unknown]);

        $this->actingAs(User::factory()->create())->post(route('recheck.store', $camera), ['state' => 'live'])->assertRedirect();

        $this->assertSame(['status' => 'live'], CameraSubmission::sole()->proposed);
    }

    public function test_the_image_date_becomes_the_last_seen_date_when_approved(): void
    {
        $this->travelTo('2026-12-19 10:00:00');
        $camera = Camera::factory()->create(['status' => CameraStatus::Live, 'last_observed_at' => '2024-03-28']);

        $this->actingAs(User::factory()->create())
            ->post(route('recheck.store', $camera), ['state' => 'live', 'seen_month' => '5', 'seen_year' => '2025'])
            ->assertRedirect();

        $s = CameraSubmission::sole();
        $this->assertSame('2025-05-01', $s->observed_at->toDateString());

        app(SubmissionReviewer::class)->approve($s, User::factory()->admin()->create());

        $camera->refresh();
        $this->assertSame('2025-05-01', $camera->last_observed_at->toDateString());
        $this->assertSame(CameraStatus::Live, $camera->status);
    }

    public function test_an_image_older_than_our_record_is_refused(): void
    {
        $this->travelTo('2026-12-19 10:00:00');
        $user = User::factory()->create();
        $camera = Camera::factory()->create(['last_observed_at' => '2024-03-28']);
        $send = fn (array $seen) => $this->actingAs($user)->post(route('recheck.store', $camera), ['state' => 'destroyed'] + $seen);

        $send(['seen_month' => '2', 'seen_year' => '2024'])->assertSessionHasErrors('seen');
        $send(['seen_month' => '1', 'seen_year' => '2027'])->assertSessionHasErrors('seen');
        $send(['seen_month' => '13', 'seen_year' => '2025'])->assertSessionHasErrors('seen');
        $send(['seen_month' => '5'])->assertSessionHasErrors('seen');
        $send(['seen_year' => '2025'])->assertSessionHasErrors('seen');
        $this->assertSame(0, CameraSubmission::count());

        // The same month as our record is as good as our record.
        $send(['seen_month' => '3', 'seen_year' => '2024'])->assertSessionHasNoErrors();
        $this->assertSame(1, CameraSubmission::count());
    }

    public function test_the_page_script_gets_a_plain_answer(): void
    {
        $user = User::factory()->create();
        $camera = Camera::factory()->create(['last_observed_at' => '2024-03-28']);

        $this->actingAs($user)->postJson(route('recheck.store', $camera), ['state' => 'removed'])
            ->assertCreated()
            ->assertJsonPath('message', "Thanks. Your report on camera #{$camera->id} will show on the map once it has been checked.");

        $this->actingAs($user)->postJson(route('recheck.store', $camera), ['state' => 'removed', 'seen_month' => '1', 'seen_year' => '2020'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That image is older than our record of this camera, from March 2024.');
    }

    public function test_an_unknown_state_is_refused(): void
    {
        $camera = Camera::factory()->create();

        $this->actingAs(User::factory()->create())->post(route('recheck.store', $camera), ['state' => 'unknown'])
            ->assertSessionHasErrors('state');
        $this->actingAs(User::factory()->create())->post(route('recheck.store', $camera), [])
            ->assertSessionHasErrors('state');
    }

    public function test_a_camera_i_have_reported_leaves_my_list_until_it_is_reviewed(): void
    {
        $me = User::factory()->create();
        $mine = Camera::factory()->create();
        $theirs = Camera::factory()->create();
        $reviewed = Camera::factory()->create();
        $update = ['type' => 'update', 'proposed' => ['status' => 'destroyed']];
        CameraSubmission::factory()->for($me)->create($update + ['camera_id' => $mine->id]);
        CameraSubmission::factory()->create($update + ['camera_id' => $theirs->id]);
        CameraSubmission::factory()->for($me)->create($update + ['camera_id' => $reviewed->id, 'state' => 'rejected']);

        $this->actingAs($me)->get(route('recheck.index'))
            ->assertDontSee("Camera #{$mine->id}")
            ->assertSee("Camera #{$theirs->id}")
            ->assertSee("Camera #{$reviewed->id}");
    }

    public function test_near_me_lists_the_closest_cameras_first(): void
    {
        $far = Camera::factory()->create(['lat' => 51.60, 'lng' => 0.10, 'last_observed_at' => '2023-01-01']);
        $near = Camera::factory()->create(['lat' => 51.501, 'lng' => -0.121, 'last_observed_at' => '2024-06-01']);
        $mid = Camera::factory()->create(['lat' => 51.52, 'lng' => -0.10, 'last_observed_at' => '2024-01-01']);

        $this->actingAs(User::factory()->create())->post(route('recheck.near'), ['lat' => 51.5, 'lng' => -0.12])
            ->assertOk()
            ->assertSeeInOrder(["Camera #{$near->id}", "Camera #{$mid->id}", "Camera #{$far->id}"]);

        $this->actingAs(User::factory()->create())->post(route('recheck.near'), ['lat' => 'x'])
            ->assertSessionHasErrors(['lat', 'lng']);
    }

    public function test_a_removed_camera_cannot_be_checked_but_a_lez_camera_can(): void
    {
        $user = User::factory()->create();
        $removed = Camera::factory()->create(['status' => CameraStatus::Removed]);
        $lez = Camera::factory()->create(['zone_code' => 'lez']);

        $this->actingAs($user)->post(route('recheck.store', $removed), ['state' => 'live'])->assertNotFound();
        $this->actingAs($user)->post(route('recheck.store', $lez), ['state' => 'live'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('camera_submissions', ['camera_id' => $lez->id]);
    }

    public function test_a_banned_user_cannot_send_a_check(): void
    {
        $camera = Camera::factory()->create();

        $this->actingAs(User::factory()->banned()->create())
            ->post(route('recheck.store', $camera), ['state' => 'destroyed'])->assertForbidden();
        $this->assertSame(0, CameraSubmission::count());
    }

    public function test_the_daily_limit_applies_to_users_but_not_admins(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();
        CameraSubmission::factory()->count(20)->for($user)->create();
        CameraSubmission::factory()->count(20)->for($admin)->create();
        $camera = Camera::factory()->create();

        $this->actingAs($user)->post(route('recheck.store', $camera), ['state' => 'destroyed'])->assertStatus(429);
        $this->actingAs($admin)->post(route('recheck.store', $camera), ['state' => 'destroyed'])->assertRedirect();
    }

    public function test_my_submissions_describes_a_sighting(): void
    {
        $me = User::factory()->create();
        $camera = Camera::factory()->create();
        CameraSubmission::factory()->for($me)->create([
            'type' => 'update', 'camera_id' => $camera->id, 'proposed' => [], 'observed_at' => '2025-05-01', 'note' => null,
        ]);

        $this->actingAs($me)->get(route('submissions.index'))
            ->assertSee('Seen as recorded')
            ->assertSee('Street View image from May 2025');
    }
}
