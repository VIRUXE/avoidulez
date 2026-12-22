<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\StreetViewCheck;
use App\Models\User;
use App\Services\StreetView\StreetViewBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class StreetViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.street_view' => ['key' => 'test-key', 'monthly_images' => 5000]]);
        Http::preventStrayRequests();
        $this->app->useStoragePath(sys_get_temp_dir().'/street-view-test-'.getmypid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(sys_get_temp_dir().'/street-view-test-'.getmypid());
        parent::tearDown();
    }

    private function check(Camera $camera, array $values = []): StreetViewCheck
    {
        return StreetViewCheck::create($values + [
            'camera_id' => $camera->id, 'pano_id' => 'PANO', 'heading' => 90, 'newer_image' => true, 'looked_up_at' => now(),
        ]);
    }

    private function metadata(string $date, string $copyright = '© Google'): array
    {
        // About 15 metres south of the camera at 51.5, -0.12, so the view faces north.
        return ['status' => 'OK', 'pano_id' => 'P1', 'date' => $date, 'copyright' => $copyright, 'location' => ['lat' => 51.499865, 'lng' => -0.12]];
    }

    public function test_lookup_saves_a_link_facing_the_camera_and_uses_no_images(): void
    {
        Http::fake(['*/streetview/metadata*' => Http::response($this->metadata('2025-05'))]);
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12, 'last_observed_at' => '2024-03-28']);
        $removed = Camera::factory()->create(['status' => CameraStatus::Removed]);

        $this->artisan('cameras:street-view lookup')->assertSuccessful();

        $check = StreetViewCheck::sole();
        $this->assertSame([$camera->id, 'P1', 0, true], [$check->camera_id, $check->pano_id, $check->heading, $check->newer_image]);
        $this->assertStringEndsWith('viewpoint=51.5,-0.12&pano=P1&heading=0', $camera->refresh()->streetViewUrl());
        $this->assertSame(0, app(StreetViewBudget::class)->used());

        // A second run has nothing left to ask.
        $sent = count(Http::recorded());
        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertCount($sent, Http::recorded());
    }

    public function test_a_picture_from_the_same_month_is_not_newer(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12, 'last_observed_at' => '2024-03-28']);
        Http::fake(['*' => Http::response($this->metadata('2024-03'))]);
        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertFalse($camera->streetViewCheck->newer_image);
    }

    public function test_public_uploads_are_ignored(): void
    {
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12]);
        Http::fake(['*' => Http::response($this->metadata('2026-01', '© Somebody'))]);
        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertNull($camera->streetViewCheck->pano_id);
        $this->assertFalse($camera->streetViewCheck->newer_image);
    }

    public function test_a_refused_lookup_stops_and_saves_nothing(): void
    {
        Camera::factory()->create();
        Http::fake(['*' => Http::response(['status' => 'REQUEST_DENIED'])]);

        $this->artisan('cameras:street-view lookup')->expectsOutputToContain('REQUEST_DENIED')->assertFailed();
        $this->assertSame(0, StreetViewCheck::count());
    }

    public function test_a_passing_error_is_retried(): void
    {
        Sleep::fake();
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12]);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            return Http::response(++$calls <= 9 ? ['status' => 'UNKNOWN_ERROR'] : $this->metadata('2025-05'));
        });

        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertSame('P1', $camera->streetViewCheck->pano_id);
        Sleep::assertSleptTimes(1);
    }

    public function test_one_broken_spot_does_not_stop_the_lookup(): void
    {
        Sleep::fake();
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.12]);
        Http::fake(fn ($request) => Http::response(
            str_contains(urldecode($request->url()), 'location=51.500144,-0.120000') ? ['status' => 'UNKNOWN_ERROR'] : $this->metadata('2025-05'),
        ));

        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertSame('P1', $camera->streetViewCheck->pano_id);
        Sleep::assertNeverSlept();
    }

    public function test_images_stop_at_the_monthly_limit_and_start_again_next_month(): void
    {
        config(['services.street_view.monthly_images' => 2]);
        $this->travelTo('2026-12-22 12:00:00');
        Http::fake(['*' => Http::response('jpeg')]);
        Camera::factory()->count(3)->create()->each(fn ($camera) => $this->check($camera));

        $this->artisan('cameras:street-view images')->expectsOutputToContain('limit is used up')->assertSuccessful();
        Http::assertSentCount(2);
        $this->artisan('cameras:street-view images')->assertSuccessful();
        Http::assertSentCount(2);

        $this->travelTo('2027-01-02 12:00:00');
        $this->artisan('cameras:street-view images')->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertSame([2, 1], DB::table('street_view_usage')->orderBy('month')->pluck('images')->map(fn ($n) => (int) $n)->all());
    }

    public function test_images_start_with_the_states_a_newer_picture_can_contradict(): void
    {
        Http::fake(['*' => Http::response('jpeg')]);
        $ids = [];
        foreach ([CameraStatus::Unknown, CameraStatus::Live, CameraStatus::Obscured, CameraStatus::Destroyed] as $status) {
            $camera = Camera::factory()->create(['status' => $status]);
            $this->check($camera);
            $ids[] = $camera->id;
        }

        foreach (array_reverse($ids) as $n => $id) {
            $this->artisan('cameras:street-view images --limit=1')->assertSuccessful();
            $this->assertFileExists(storage_path("app/private/street-view/{$id}.jpg"));
            Http::assertSentCount($n + 1);
        }
    }

    public function test_looking_around_starts_with_a_known_state(): void
    {
        Http::fake(['*' => Http::response($this->picture())]);
        $done = ['result' => 'unclear', 'checked_pano_id' => 'PANO', 'checked_at' => now()];
        $this->check(Camera::factory()->create(['status' => CameraStatus::Unknown]), $done);
        $destroyed = Camera::factory()->create(['status' => CameraStatus::Destroyed]);
        $this->check($destroyed, $done);

        $this->artisan('cameras:street-view around --limit=1')->assertSuccessful();
        $this->assertFileExists(storage_path("app/private/street-view/around/{$destroyed->id}_45.jpg"));
    }

    private function picture(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(640, 640));

        return ob_get_clean();
    }

    public function test_a_doubtful_result_needs_the_enlarged_view(): void
    {
        Http::fake(['*' => Http::response($this->picture())]);
        $camera = Camera::factory()->create();
        $this->check($camera);
        $this->artisan('cameras:street-view images')->assertSuccessful();
        $large = storage_path("app/private/street-view/large/{$camera->id}.jpg");
        $this->assertSame([1280, 960], array_slice(getimagesize($large), 0, 2));

        $file = storage_path('results.json');
        foreach (['unclear', 'pole_cut', 'no_camera'] as $result) {
            file_put_contents($file, json_encode([$camera->id => ['result' => $result, 'note' => 'by the gate']]));
            $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])
                ->expectsOutputToContain('Nothing recorded')->assertFailed();
            $this->assertNull($camera->streetViewCheck()->first()->result);
        }

        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--enlarged' => true])->assertSuccessful();
        $this->assertSame('no_camera', $camera->streetViewCheck()->first()->result);
        $this->assertFileDoesNotExist($large);
    }

    public function test_second_looks_come_before_everything_else(): void
    {
        Http::fake(['*' => Http::response($this->picture())]);
        $this->check(Camera::factory()->create(['status' => CameraStatus::Unknown]));
        $again = Camera::factory()->create(['status' => CameraStatus::Live]);
        $this->check($again, ['result' => 'unclear', 'checked_at' => now()]);

        $this->artisan('cameras:street-view images --limit=1')->assertSuccessful();
        $this->assertFileExists(storage_path("app/private/street-view/{$again->id}.jpg"));
    }

    public function test_an_unsettled_camera_is_looked_at_from_the_other_directions(): void
    {
        Http::fake(['*' => Http::response($this->picture())]);
        $camera = Camera::factory()->create();
        $check = $this->check($camera, ['heading' => 30, 'result' => 'unclear', 'checked_pano_id' => 'PANO', 'checked_at' => now()]);
        $this->check(Camera::factory()->create(), ['result' => 'camera_seen', 'checked_pano_id' => 'PANO', 'checked_at' => now()]);

        $this->artisan('cameras:street-view around')->assertSuccessful();
        $this->assertSame(['255', '300', '345', '75', '120', '165', '210'], collect(Http::recorded())->map(fn ($r) => (string) $r[0]['heading'])->all());
        $this->assertSame(7, app(StreetViewBudget::class)->used());
        $around = storage_path("app/private/street-view/around/{$camera->id}_-90.jpg");
        $this->assertSame(1280, getimagesize($around)[0]);

        // Nothing is fetched twice.
        $this->artisan('cameras:street-view around')->assertSuccessful();
        $this->assertSame(7, app(StreetViewBudget::class)->used());

        $file = tempnam(sys_get_temp_dir(), 'sv');
        file_put_contents($file, json_encode([$camera->id => ['result' => 'camera_seen', 'note' => 'left', 'turn' => 30]]));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--around' => true])->assertFailed();
        file_put_contents($file, json_encode([$camera->id => ['result' => 'camera_seen', 'note' => 'left', 'turn' => -90]]));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--around' => true])->assertSuccessful();
        $this->assertSame(300, $check->refresh()->heading);
        $this->assertFileDoesNotExist($around);

        // A later lookup that finds the same panorama leaves the view facing the camera.
        $check->update(['pano_id' => 'P1', 'looked_up_at' => now()->subYear()]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response($this->metadata(now()->format('Y-m')))]);
        $this->artisan('cameras:street-view lookup')->assertSuccessful();
        $this->assertSame(300, $check->refresh()->heading);
        unlink($file);
    }

    public function test_a_camera_stays_to_look_around_until_that_is_done(): void
    {
        $check = $this->check(Camera::factory()->create());
        $file = tempnam(sys_get_temp_dir(), 'sv');
        file_put_contents($file, json_encode([$check->camera_id => 'unclear']));

        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--enlarged' => true])->assertSuccessful();
        $this->assertSame(1, StreetViewCheck::toLookAround()->count());
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--enlarged' => true, '--around' => true])->assertSuccessful();
        $this->assertSame(0, StreetViewCheck::toLookAround()->count());
        unlink($file);
    }

    public function test_the_daily_refusal_is_explained(): void
    {
        Http::fake(['*' => Http::response('', 403)]);
        $this->check(Camera::factory()->create());
        $this->artisan('cameras:street-view images')->expectsOutputToContain('daily limit')->assertFailed();
    }

    public function test_the_month_follows_pacific_time(): void
    {
        $this->travelTo('2027-01-01 05:00:00');
        $this->assertSame('2026-12', app(StreetViewBudget::class)->month());
    }

    public function test_recording_keeps_the_result_and_date_and_deletes_the_picture(): void
    {
        $this->travelTo('2026-12-22 12:00:00');
        Http::fake(['*' => Http::response('jpeg')]);
        $camera = Camera::factory()->create(['status' => CameraStatus::Unknown]);
        $this->check($camera);
        $this->artisan('cameras:street-view images')->assertSuccessful();
        $image = storage_path("app/private/street-view/{$camera->id}.jpg");
        $this->assertFileExists($image);

        $file = storage_path('results.json');
        file_put_contents($file, json_encode([$camera->id => ['result' => 'camera_seen', 'note' => 'left']]));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->assertSuccessful();

        $this->assertFileDoesNotExist($image);
        $this->assertSame('camera_seen', $camera->streetViewCheck->result);
        $this->assertSame(CameraStatus::Unknown, $camera->refresh()->status);
        $this->actingAs(User::factory()->create())->get(route('recheck.index'))
            ->assertSee('Camera visible, checked 22 December 2026');

        file_put_contents($file, json_encode([$camera->id => 'live']));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->assertFailed();
    }

    public function test_a_result_can_carry_a_note_on_where_to_look(): void
    {
        $camera = Camera::factory()->create();
        StreetViewCheck::create(['camera_id' => $camera->id, 'pano_id' => 'P', 'heading' => 1, 'newer_image' => true, 'looked_up_at' => now()]);
        $file = tempnam(sys_get_temp_dir(), 'sv');

        file_put_contents($file, json_encode([$camera->id => ['result' => 'camera_seen', 'note' => 'left of the light']]));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->assertSuccessful();
        $this->assertDatabaseHas('street_view_checks', ['camera_id' => $camera->id, 'result' => 'camera_seen', 'note' => 'left of the light']);

        foreach ([['note' => 'no result'], ['result' => 'camera_seen', 'note' => str_repeat('x', 256)], ['result' => 'nonsense'], 5] as $bad) {
            file_put_contents($file, json_encode([$camera->id => $bad]));
            $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->assertFailed();
        }
        file_put_contents($file, json_encode([$camera->id => 'camera_seen']));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->expectsOutputToContain('Add a note')->assertFailed();
        // The note belongs to one result, so a new result without one clears it. The doubtful check still applies.
        file_put_contents($file, json_encode([$camera->id => ['result' => 'unclear']]));
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file])->assertFailed();
        $this->artisan('cameras:street-view', ['action' => 'record', 'file' => $file, '--enlarged' => true])->assertSuccessful();
        $this->assertDatabaseHas('street_view_checks', ['camera_id' => $camera->id, 'result' => 'unclear', 'note' => null]);
        unlink($file);
    }

    public function test_every_camera_can_say_its_current_state(): void
    {
        $camera = Camera::factory()->create(['status' => CameraStatus::Destroyed]);
        $this->assertStringContainsString('no picture newer', $camera->streetViewState());

        $check = $this->check($camera);
        $state = fn () => $camera->refresh()->streetViewState();
        $this->assertStringContainsString('Not looked at yet', $state());
        $check->update(['result' => 'camera_seen', 'note' => 'left of the light']);
        $this->assertSame('A camera is there. Our map says Destroyed, so this needs a decision. Left of the light.', $state());
        $check->update(['result' => 'pole_cut', 'note' => null]);
        $this->assertSame('The pole has been cut down.', $state());
        $camera->update(['status' => CameraStatus::Live]);
        $this->assertSame('The pole has been cut down. Our map still says Live.', $state());
        $check->update(['result' => 'unclear']);
        $this->assertStringContainsString('still to be looked at', $state());
        $check->update(['looked_around' => true]);
        $this->assertStringContainsString('all the way round', $state());
    }

    public function test_recheck_puts_unsettled_cameras_with_a_newer_picture_first(): void
    {
        $oldest = Camera::factory()->create(['last_observed_at' => '2023-01-01']);
        $seen = Camera::factory()->create(['last_observed_at' => '2023-06-01']);
        $newer = Camera::factory()->create(['last_observed_at' => '2024-01-01']);
        $this->check($seen, ['result' => 'camera_seen', 'checked_pano_id' => 'PANO', 'checked_at' => now()]);
        $this->check($newer);

        $this->actingAs(User::factory()->create())->get(route('recheck.index'))
            ->assertSeeInOrder(["Camera #{$newer->id}", "Camera #{$oldest->id}", "Camera #{$seen->id}"]);
    }

    public function test_a_checked_camera_is_due_again_when_there_is_another_picture(): void
    {
        Http::fake(['*' => Http::response('jpeg')]);
        $check = $this->check(Camera::factory()->create(), ['result' => 'camera_seen', 'checked_pano_id' => 'PANO', 'checked_at' => now()]);

        $this->artisan('cameras:street-view images')->assertSuccessful();
        Http::assertNothingSent();

        $check->update(['pano_id' => 'NEWER']);
        $this->artisan('cameras:street-view images')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_no_setting_can_pass_the_free_allowance(): void
    {
        config(['services.street_view.monthly_images' => 50000]);
        $this->assertSame(9000, app(StreetViewBudget::class)->remaining());
    }

    public function test_nothing_is_requested_without_a_key(): void
    {
        config(['services.street_view.key' => null]);
        Http::fake();
        $this->artisan('cameras:street-view images')->assertFailed();
        Http::assertNothingSent();
    }
}
