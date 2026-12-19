<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupSyncTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();

        config(['group.sync_token' => self::TOKEN]);
    }

    private function fbPost(array $overrides = []): array
    {
        return array_merge([
            'fb_id' => '111',
            'permalink' => 'https://www.facebook.com/groups/1/posts/111/',
            'author' => 'Jane',
            'posted_at' => '2026-12-18T10:00:00Z',
            'text' => '#1234 painted over',
            'photos' => [],
            'comments' => [],
        ], $overrides);
    }

    private function payload(array $posts, string $mode = 'auto'): array
    {
        return ['mode' => $mode, 'scanned_at' => '2026-12-19T09:00:00Z', 'posts' => $posts];
    }

    private function sync(array $payload, string $token = self::TOKEN)
    {
        return $this->postJson('/api/group-sync', $payload, ['X-Group-Token' => $token]);
    }

    public function test_sync_is_refused_when_no_token_is_configured(): void
    {
        config(['group.sync_token' => '']);

        $this->postJson('/api/group-sync', $this->payload([$this->fbPost()]))->assertStatus(503);
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->sync($this->payload([$this->fbPost()]), 'wrong-token')->assertStatus(401);
    }

    public function test_the_token_can_come_from_the_authorization_header(): void
    {
        $this->postJson('/api/group-sync', $this->payload([]), ['Authorization' => 'Bearer '.self::TOKEN])->assertOk();
    }

    public function test_an_empty_post_list_is_a_valid_connection_test(): void
    {
        $this->sync($this->payload([]))
            ->assertOk()
            ->assertJsonPath('posts.new', 0)
            ->assertJsonPath('updates.applied', 0)
            ->assertJsonPath('updates.pending', 0)
            ->assertJsonPath('updates.skipped', 0);
    }

    public function test_a_confident_update_is_applied(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->sync($this->payload([$this->fbPost()]))
            ->assertOk()
            ->assertJsonPath('posts.new', 1)
            ->assertJsonPath('updates.applied', 1);

        $camera->refresh();
        $this->assertSame('obscured', $camera->status->value);
        $this->assertSame('2026-12-18', $camera->last_observed_at->toDateString());

        $submission = CameraSubmission::sole();
        $this->assertSame('approved', $submission->state);
        $this->assertSame('update', $submission->type);
        $this->assertSame(['status' => 'obscured'], $submission->proposed);
        $this->assertSame($camera->id, $submission->camera_id);
        $this->assertSame('111', $submission->origin['post']);
        $this->assertNull($submission->origin['comment']);
        $this->assertSame('https://www.facebook.com/groups/1/posts/111/', $submission->origin['permalink']);

        $change = CameraChange::sole();
        $this->assertSame('live', $change->before['status']);
        $this->assertSame('obscured', $change->after['status']);

        $this->assertSame(1, GroupPost::count());
        $this->assertSame('Facebook group', $submission->user->name);
        $this->assertTrue($submission->user->isAdmin());
    }

    public function test_review_mode_queues_everything(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->sync($this->payload([$this->fbPost()], 'review'))
            ->assertOk()
            ->assertJsonPath('updates.pending', 1)
            ->assertJsonPath('updates.applied', 0);

        $this->assertSame('live', $camera->fresh()->status->value);
        $this->assertSame('pending', CameraSubmission::sole()->state);
    }

    public function test_a_rescan_changes_nothing(): void
    {
        Camera::factory()->create(['source_ref' => 1234]);

        $payload = $this->payload([$this->fbPost()]);

        $this->sync($payload)->assertJsonPath('updates.applied', 1);

        $this->sync($payload)
            ->assertOk()
            ->assertJsonPath('posts.new', 0)
            ->assertJsonPath('posts.seen', 1)
            ->assertJsonPath('updates.applied', 0)
            ->assertJsonPath('updates.pending', 0);

        $this->assertSame(1, CameraSubmission::count());
    }

    public function test_a_new_comment_is_read_on_its_own(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->sync($this->payload([$this->fbPost()]));

        $comment = ['fb_id' => 'c1', 'author' => 'Sam', 'posted_at' => '2026-12-19T08:00:00Z', 'text' => '#1234 replaced, working again', 'photos' => []];

        $this->sync($this->payload([$this->fbPost(['comments' => [$comment]])]))
            ->assertOk()
            ->assertJsonPath('comments.new', 1)
            ->assertJsonPath('updates.applied', 1);

        $this->assertSame('live', $camera->fresh()->status->value);
        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_a_comment_without_its_own_number_speaks_for_the_post(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->sync($this->payload([$this->fbPost()]));

        $comment = ['fb_id' => 'c2', 'author' => 'Sam', 'posted_at' => '2026-12-19T08:00:00Z', 'text' => 'still there', 'photos' => []];

        $this->sync($this->payload([$this->fbPost(['comments' => [$comment]])]))
            ->assertOk()
            ->assertJsonPath('comments.new', 1)
            ->assertJsonPath('updates.applied', 1);

        // "Still there" names no state: the camera keeps its status but the
        // date it was last seen moves on.
        $camera->refresh();
        $this->assertSame('obscured', $camera->status->value);
        $this->assertSame('2026-12-19', $camera->last_observed_at->toDateString());

        $seen = CameraSubmission::orderBy('id')->skip(1)->take(1)->sole();
        $this->assertSame([], $seen->proposed);
        $this->assertSame('2026-12-19', $seen->observed_at->toDateString());
        $this->assertSame('c2', $seen->origin['comment']);
    }

    public function test_an_edited_post_is_read_again(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->sync($this->payload([$this->fbPost()]));

        $this->sync($this->payload([$this->fbPost(['text' => '#1234 replaced, working again'])]))
            ->assertOk()
            ->assertJsonPath('updates.applied', 1);

        $this->assertSame('live', $camera->fresh()->status->value);
    }

    public function test_an_unknown_camera_number_waits_for_a_person(): void
    {
        $this->sync($this->payload([$this->fbPost(['text' => '#9999 painted over'])]))
            ->assertOk()
            ->assertJsonPath('updates.pending', 1)
            ->assertJsonPath('updates.applied', 0);

        $submission = CameraSubmission::sole();
        $this->assertSame('update', $submission->type);
        $this->assertNull($submission->camera_id);
        $this->assertSame(['status' => 'obscured'], $submission->proposed);
        $this->assertStringContainsString('#9999', $submission->note);

        // It waits in review mode too.
        $this->sync($this->payload([$this->fbPost(['fb_id' => '222', 'text' => '#9999 painted over'])], 'review'))
            ->assertJsonPath('updates.pending', 1);

        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_coordinates_without_a_number_create_a_new_camera(): void
    {
        $this->sync($this->payload([$this->fbPost(['text' => 'Brand new one at 51.5012, -0.1234 near the station'])]))
            ->assertOk()
            ->assertJsonPath('updates.applied', 1);

        $camera = Camera::where('source', 'community')->sole();
        $this->assertSame(51.5012, (float) $camera->lat);
        $this->assertSame(-0.1234, (float) $camera->lng);
        $this->assertSame('unknown', $camera->status->value);
        $this->assertNull($camera->source_ref);
        $this->assertSame('new', CameraSubmission::sole()->type);
    }

    public function test_comments_are_deduped_by_their_facebook_id(): void
    {
        Camera::factory()->create(['source_ref' => 1234]);

        $comment = ['fb_id' => 'c1', 'author' => 'Sam', 'posted_at' => '2026-12-19T08:00:00Z', 'text' => '#1234 stickered again', 'photos' => []];
        $payload = $this->payload([$this->fbPost(['comments' => [$comment]])]);

        $this->sync($payload);
        $this->sync($payload);
        $this->sync($payload);

        $this->assertSame(1, GroupComment::count());
        // The post and the comment each report once; the extra syncs add nothing.
        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_validation_rejects_a_post_without_an_id(): void
    {
        $this->sync($this->payload([['text' => 'no id here']]))->assertStatus(422);
    }

    public function test_the_preflight_answers_without_a_token(): void
    {
        $this->options('/api/group-sync')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_the_group_user_is_created_once(): void
    {
        $this->sync($this->payload([$this->fbPost()]));
        $this->sync($this->payload([$this->fbPost(['fb_id' => '333'])]));

        $user = User::where('email', config('group.user_email'))->sole();
        $this->assertSame(User::ROLE_ADMIN, $user->role);
        $this->assertSame(2, $user->submissions()->count());
    }
}
