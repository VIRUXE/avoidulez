<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Filament\Resources\Cameras\Pages\CreateCamera;
use App\Filament\Resources\Cameras\Pages\EditCamera;
use App\Filament\Resources\Cameras\Pages\ListCameras;
use App\Filament\Resources\CameraSubmissions\Pages\ListCameraSubmissions;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\User;
use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/admin', '/admin/camera-submissions', '/admin/cameras', '/admin/users'];

    public function test_guests_are_sent_to_the_site_sign_in(): void
    {
        foreach (self::PAGES as $page) {
            $this->get($page)->assertRedirect(route('sign-in'));
        }
        $this->get('/admin/login')->assertNotFound();
    }

    public function test_ordinary_users_are_refused(): void
    {
        $user = User::factory()->create();
        foreach (self::PAGES as $page) {
            $this->actingAs($user)->get($page)->assertForbidden();
        }
    }

    public function test_admins_can_open_every_section(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (self::PAGES as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }
    }

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    public function test_each_camera_shows_its_street_view_check(): void
    {
        $this->admin();
        [$seen, $unclear, $new] = Camera::factory()->count(3)->create();
        foreach ([[$seen, 'camera_seen', 'dark camera on arm left of the traffic light'], [$unclear, 'unclear', null]] as [$camera, $result, $note]) {
            \App\Models\StreetViewCheck::create(['camera_id' => $camera->id, 'pano_id' => 'PANO'.$camera->id, 'heading' => 90, 'newer_image' => true,
                'looked_up_at' => now(), 'result' => $result, 'note' => $note, 'checked_at' => '2026-12-22 10:00:00']);
        }

        Livewire::test(ListCameras::class)
            ->assertSee('Camera visible')->assertSee('Dark camera on arm left of the traffic light')->assertSee('22 Dec 2026')->assertSee('PANO'.$seen->id)
            ->filterTable('street_view', 'camera_seen')->assertCanSeeTableRecords([$seen])->assertCanNotSeeTableRecords([$unclear, $new])
            ->filterTable('street_view', 'none')->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$seen, $unclear])
            ->removeTableFilters()->sortTable('streetViewCheck.checked_at')->assertCanSeeTableRecords([$seen, $unclear, $new]);

        Livewire::test(EditCamera::class, ['record' => $seen->id])
            ->assertSee('Camera visible')->assertSee('Dark camera on arm left of the traffic light')->assertSee('PANO'.$seen->id)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('camera_seen', $seen->streetViewCheck()->value('result'));
        Livewire::test(EditCamera::class, ['record' => $new->id])->assertSee('Not checked yet');
        $this->get('/admin/cameras/create')->assertOk()->assertDontSee('Street View check');
    }

    public function test_the_edit_page_shows_street_view_when_there_is_a_key(): void
    {
        $this->admin();
        $camera = Camera::factory()->create();
        \App\Models\StreetViewCheck::create(['camera_id' => $camera->id, 'pano_id' => 'PANO1', 'heading' => 0, 'newer_image' => true, 'looked_up_at' => now()]);

        config(['services.street_view.embed_key' => null]);
        Livewire::test(EditCamera::class, ['record' => $camera->id])->assertOk()->assertDontSeeHtml('<iframe');

        config(['services.street_view.embed_key' => 'EMBED']);
        Livewire::test(EditCamera::class, ['record' => $camera->id])
            ->assertSeeHtml('maps/embed/v1/streetview?key=EMBED&amp;pano=PANO1')->assertSeeHtml('heading=0');
        $this->get('/recheck')->assertDontSee('EMBED');
        $this->assertStringNotContainsString('pano=', Camera::factory()->create()->streetViewEmbedUrl());
    }

    public function test_the_dashboard_shows_the_counts(): void
    {
        $this->admin();
        CameraSubmission::factory()->count(3)->create();
        Camera::factory()->count(2)->create(['status' => CameraStatus::Destroyed]);

        $this->get('/admin')->assertOk()
            ->assertSee('Pending submissions')->assertSee('Cameras')->assertSee('Users')->assertSee('Last camera change');
    }

    public function test_the_dashboard_shows_the_last_weeks_planner_counters(): void
    {
        $this->admin();
        $today = now()->toDateString();
        \App\Models\PlannerStat::insert([
            ['day' => $today, 'event' => 'route_clear', 'count' => 6, 'total_ms' => 0],
            ['day' => $today, 'event' => 'route_caution', 'count' => 1, 'total_ms' => 0],
            ['day' => $today, 'event' => 'route_cameras', 'count' => 2, 'total_ms' => 0],
            ['day' => $today, 'event' => 'route_none', 'count' => 1, 'total_ms' => 0],
            ['day' => $today, 'event' => 'fail_from_too_far', 'count' => 2, 'total_ms' => 0],
            ['day' => $today, 'event' => 'fail_to_too_far', 'count' => 3, 'total_ms' => 0],
            ['day' => $today, 'event' => 'fail_too_far_outside', 'count' => 4, 'total_ms' => 0],
            ['day' => $today, 'event' => 'fail_no_route', 'count' => 5, 'total_ms' => 0],
            ['day' => $today, 'event' => 'place_not_found', 'count' => 7, 'total_ms' => 0],
            ['day' => $today, 'event' => 'place_outside_area', 'count' => 8, 'total_ms' => 0],
            ['day' => $today, 'event' => 'place_search_failed', 'count' => 9, 'total_ms' => 0],
            ['day' => $today, 'event' => 'graph_loaded', 'count' => 4, 'total_ms' => 10000],
            ['day' => now()->subDays(30)->toDateString(), 'event' => 'route_clear', 'count' => 500, 'total_ms' => 0],
        ]);

        $this->get('/admin')->assertOk()
            ->assertSee('Routes planned, last 7 days')
            ->assertSee('6 camera-free, 1 past disabled cameras, 2 past working cameras, 15 failed')
            ->assertSee('Failed routes, last 7 days')
            ->assertSee('2 start too far from a road, 3 destination too far from a road, 4 too far outside London, 5 no way through, 1 reason not recorded')
            ->assertSee('Places not accepted, last 7 days')
            ->assertSee('7 not found, 8 too far from London, 9 place search not working')
            ->assertSee('Road map load, last 7 days')->assertSee('2.5 s')
            ->assertSee('average over 4 loads');
    }

    public function test_no_admin_page_offers_to_create_submissions_or_users(): void
    {
        $this->admin();

        $this->get('/admin/camera-submissions/create')->assertNotFound();
        $this->get('/admin/users/create')->assertNotFound();
    }

    public function test_the_queue_shows_pending_submissions_first(): void
    {
        $this->admin();
        $pending = CameraSubmission::factory()->create();
        $done = CameraSubmission::factory()->create(['state' => 'rejected', 'review_note' => 'no']);

        Livewire::test(ListCameraSubmissions::class)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$done])
            ->removeTableFilter('state')
            ->assertCanSeeTableRecords([$pending, $done]);
    }

    public function test_the_queue_describes_a_sighting_and_its_image_date(): void
    {
        $this->admin();
        $camera = Camera::factory()->create();
        CameraSubmission::factory()->create([
            'type' => 'update', 'camera_id' => $camera->id, 'proposed' => [], 'observed_at' => '2025-05-01',
        ]);

        Livewire::test(ListCameraSubmissions::class)
            ->assertSee('Seen as recorded')
            ->assertSee('May 2025');
    }

    public function test_the_camera_list_starts_with_the_latest_changed(): void
    {
        $this->admin();
        [$edited, $checked, $old] = Camera::factory()->count(3)->create(['updated_at' => now()->subDays(5)]);
        Camera::whereKey($edited->id)->update(['updated_at' => now()->subDay()]);
        $checked->streetViewCheck()->create(['result' => 'camera_seen', 'checked_at' => now(), 'looked_up_at' => now()]);
        $old->streetViewCheck()->create(['result' => 'unclear', 'checked_at' => now()->subDays(9), 'looked_up_at' => now()]);

        Livewire::test(ListCameras::class)
            ->assertCanSeeTableRecords([$checked, $edited, $old], inOrder: true)
            ->sortTable('changed_at')
            ->assertCanSeeTableRecords([$old, $edited, $checked], inOrder: true);
    }

    public function test_the_camera_list_links_each_camera_to_street_view(): void
    {
        $this->admin();
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12]);

        Livewire::test(ListCameras::class)
            ->assertTableActionHasUrl('streetView', $camera->streetViewUrl(), $camera)
            ->assertTableActionShouldOpenUrlInNewTab('streetView', $camera);
    }

    public function test_approving_from_the_queue_changes_the_camera(): void
    {
        $admin = $this->admin();
        $camera = Camera::factory()->create(['status' => CameraStatus::Live]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'destroyed']]);

        Livewire::test(ListCameraSubmissions::class)->callTableAction('approve', $s)->assertHasNoTableActionErrors();

        $this->assertSame('approved', $s->fresh()->state);
        $this->assertSame($admin->id, $s->fresh()->reviewed_by);
        $this->assertSame(CameraStatus::Destroyed, $camera->fresh()->status);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $this->admin();
        $s = CameraSubmission::factory()->create();

        Livewire::test(ListCameraSubmissions::class)
            ->callTableAction('reject', $s, data: ['review_note' => ''])
            ->assertHasTableActionErrors(['review_note' => 'required']);
        $this->assertSame('pending', $s->fresh()->state);

        Livewire::test(ListCameraSubmissions::class)
            ->callTableAction('reject', $s, data: ['review_note' => 'Could not find it'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('rejected', $s->fresh()->state);
        $this->assertSame('Could not find it', $s->fresh()->review_note);
    }

    public function test_a_refused_approval_shows_a_message_and_changes_nothing(): void
    {
        $this->admin();
        $camera = Camera::factory()->create(['status' => CameraStatus::Removed]);
        $s = CameraSubmission::factory()->create(['type' => 'update', 'camera_id' => $camera->id, 'proposed' => ['status' => 'live']]);

        Livewire::test(ListCameraSubmissions::class)->callTableAction('approve', $s)->assertNotified();

        $this->assertSame('pending', $s->fresh()->state);
        $this->assertSame(CameraStatus::Removed, $camera->fresh()->status);
    }

    public function test_reviewed_submissions_cannot_be_reviewed_again(): void
    {
        $this->admin();
        $s = CameraSubmission::factory()->create(['state' => 'approved']);

        Livewire::test(ListCameraSubmissions::class)
            ->removeTableFilter('state')
            ->assertTableActionHidden('approve', $s)
            ->assertTableActionHidden('reject', $s);
    }

    public function test_editing_a_camera_records_history_and_protects_it_from_reimport(): void
    {
        $admin = $this->admin();
        $camera = Camera::factory()->create(['status' => CameraStatus::Live, 'lat' => 51.5, 'lng' => -0.1]);

        Livewire::test(EditCamera::class, ['record' => $camera->getRouteKey()])
            ->fillForm(['status' => 'destroyed', 'lat' => 51.5005])
            ->call('save')
            ->assertHasNoFormErrors();

        $camera->refresh();
        $this->assertSame(CameraStatus::Destroyed, $camera->status);
        $this->assertSame(51.5005, $camera->lat);
        $this->assertTrue($camera->locally_modified);

        $change = CameraChange::sole();
        $this->assertSame($admin->id, $change->user_id);
        $this->assertNull($change->submission_id);
        $this->assertSame('live', $change->before['status']);
        $this->assertSame('destroyed', $change->after['status']);
    }

    public function test_saving_a_camera_without_changes_records_nothing(): void
    {
        $this->admin();
        $camera = Camera::factory()->create();

        Livewire::test(EditCamera::class, ['record' => $camera->getRouteKey()])->call('save')->assertHasNoFormErrors();

        $this->assertSame(0, CameraChange::count());
        $this->assertFalse($camera->fresh()->locally_modified);
    }

    public function test_a_camera_position_must_be_inside_the_covered_area(): void
    {
        $this->admin();
        $camera = Camera::factory()->create();

        Livewire::test(EditCamera::class, ['record' => $camera->getRouteKey()])
            ->fillForm(['lat' => 53.48])
            ->call('save')
            ->assertHasFormErrors(['lat']);
    }

    public function test_an_admin_can_add_a_camera(): void
    {
        $admin = $this->admin();

        Livewire::test(CreateCamera::class)
            ->fillForm(['lat' => 51.5, 'lng' => -0.12, 'status' => 'live', 'mount' => 'pole'])
            ->call('create')
            ->assertHasNoFormErrors();

        $camera = Camera::sole();
        $this->assertSame('community', $camera->source);
        $this->assertTrue($camera->locally_modified);
        $this->assertSame($admin->id, CameraChange::sole()->user_id);
        $this->assertNull(CameraChange::sole()->before);
    }

    public function test_mark_removed_hides_a_camera_from_the_planner(): void
    {
        $this->admin();
        $camera = Camera::factory()->create();

        Livewire::test(ListCameras::class)->callTableAction('markRemoved', $camera);

        $this->assertSame(CameraStatus::Removed, $camera->fresh()->status);
        $this->assertTrue($camera->fresh()->locally_modified);
        $this->assertSame(1, CameraChange::count());
        $this->assertSame([], $this->getJson(route('api.cameras'))->json('cameras'));
    }

    public function test_users_can_be_banned_and_promoted(): void
    {
        $this->admin();
        $user = User::factory()->create();

        Livewire::test(ListUsers::class)->callTableAction('ban', $user);
        $this->assertTrue($user->fresh()->isBanned());
        Livewire::test(ListUsers::class)->callTableAction('unban', $user);
        $this->assertFalse($user->fresh()->isBanned());

        Livewire::test(ListUsers::class)->callTableAction('makeAdmin', $user);
        $this->assertTrue($user->fresh()->isAdmin());
        Livewire::test(ListUsers::class)->callTableAction('removeAdmin', $user);
        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_an_admin_cannot_ban_or_demote_themself(): void
    {
        $admin = $this->admin();

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('ban', $admin)
            ->assertTableActionHidden('removeAdmin', $admin);
    }
}
