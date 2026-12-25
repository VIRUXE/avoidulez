<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();

        config(['feeds.token' => self::TOKEN]);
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

    private function send(array $payload, string $token = self::TOKEN)
    {
        return $this->postJson('/api/feeds', $payload, ['X-Feed-Token' => $token]);
    }

    public function test_an_unconfigured_endpoint_refuses_everything(): void
    {
        config(['feeds.token' => '']);

        $this->postJson('/api/feeds', $this->payload([$this->fbPost()]))->assertStatus(503);
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->send($this->payload([$this->fbPost()]), 'wrong-token')->assertStatus(401);
    }

    public function test_the_token_can_come_from_the_authorization_header(): void
    {
        $this->postJson('/api/feeds', $this->payload([]), ['Authorization' => 'Bearer '.self::TOKEN])->assertOk();
    }

    public function test_an_empty_post_list_is_a_valid_connection_test(): void
    {
        $this->send($this->payload([]))
            ->assertOk()
            ->assertJsonPath('posts.new', 0)
            ->assertJsonPath('updates.applied', 0)
            ->assertJsonPath('updates.pending', 0)
            ->assertJsonPath('updates.skipped', 0);
    }

    public function test_a_confident_update_is_applied(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->send($this->payload([$this->fbPost()]))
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

        $this->assertSame(1, FeedPost::count());
        $this->assertSame('Facebook group', $submission->user->name);
        $this->assertTrue($submission->user->isAdmin());
    }

    public function test_review_mode_queues_everything(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->send($this->payload([$this->fbPost()], 'review'))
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

        $this->send($payload)->assertJsonPath('updates.applied', 1);

        $this->send($payload)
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

        $this->send($this->payload([$this->fbPost()]));

        $comment = ['fb_id' => 'c1', 'author' => 'Sam', 'posted_at' => '2026-12-19T08:00:00Z', 'text' => '#1234 replaced, working again', 'photos' => []];

        $this->send($this->payload([$this->fbPost(['comments' => [$comment]])]))
            ->assertOk()
            ->assertJsonPath('comments.new', 1)
            ->assertJsonPath('updates.applied', 1);

        $this->assertSame('live', $camera->fresh()->status->value);
        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_a_comment_without_its_own_number_speaks_for_the_post(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234]);

        $this->send($this->payload([$this->fbPost()]));

        $comment = ['fb_id' => 'c2', 'author' => 'Sam', 'posted_at' => '2026-12-19T08:00:00Z', 'text' => 'still there', 'photos' => []];

        $this->send($this->payload([$this->fbPost(['comments' => [$comment]])]))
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

        $this->send($this->payload([$this->fbPost()]));

        $this->send($this->payload([$this->fbPost(['text' => '#1234 replaced, working again'])]))
            ->assertOk()
            ->assertJsonPath('updates.applied', 1);

        $this->assertSame('live', $camera->fresh()->status->value);
    }

    public function test_an_unknown_camera_number_waits_for_a_person(): void
    {
        $this->send($this->payload([$this->fbPost(['text' => '#9999 painted over'])]))
            ->assertOk()
            ->assertJsonPath('updates.pending', 1)
            ->assertJsonPath('updates.applied', 0);

        $submission = CameraSubmission::sole();
        $this->assertSame('update', $submission->type);
        $this->assertNull($submission->camera_id);
        $this->assertSame(['status' => 'obscured'], $submission->proposed);
        $this->assertStringContainsString('#9999', $submission->note);

        // It waits in review mode too.
        $this->send($this->payload([$this->fbPost(['fb_id' => '222', 'text' => '#9999 painted over'])], 'review'))
            ->assertJsonPath('updates.pending', 1);

        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_coordinates_without_a_number_create_a_new_camera(): void
    {
        $this->send($this->payload([$this->fbPost(['text' => 'Brand new one at 51.5012, -0.1234 near the station'])]))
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

        $this->send($payload);
        $this->send($payload);
        $this->send($payload);

        $this->assertSame(1, FeedComment::count());
        // The post and the comment each report once; the extra runs add nothing.
        $this->assertSame(2, CameraSubmission::count());
    }

    public function test_validation_rejects_a_post_without_an_id(): void
    {
        $this->send($this->payload([['text' => 'no id here']]))->assertStatus(422);
    }

    public function test_the_preflight_answers_without_a_token(): void
    {
        $this->options('/api/feeds')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_the_feed_user_is_created_once(): void
    {
        $this->send($this->payload([$this->fbPost()]));
        $this->send($this->payload([$this->fbPost(['fb_id' => '333'])]));

        $user = User::where('email', config('feeds.user_email'))->sole();
        $this->assertSame(User::ROLE_ADMIN, $user->role);
        $this->assertSame(2, $user->submissions()->count());
    }

    public function test_a_multi_camera_post_updates_every_camera_it_lists(): void
    {
        $c314 = Camera::factory()->create(['source_ref' => 314, 'status' => 'obscured']);
        $c315 = Camera::factory()->create(['source_ref' => 315, 'status' => 'obscured']);
        $c317 = Camera::factory()->create(['source_ref' => 317, 'status' => 'live']);
        $c318 = Camera::factory()->create(['source_ref' => 318, 'status' => 'obscured']);

        $post = $this->fbPost([
            'fb_id' => '1475332214232783',
            'text' => 'ULEZ cameras 314 315 317 318 now live Please note cameras #314 & #315 and #317 & #318 Ramsden area have been reported as LIVE this morning.',
        ]);

        $this->send($this->payload([$post]))
            ->assertOk()
            ->assertJsonPath('updates.applied', 4)
            ->assertJsonPath('updates.pending', 0);

        foreach ([$c314, $c315, $c317, $c318] as $camera) {
            $this->assertSame('live', $camera->fresh()->status->value);
        }
    }

    public function test_a_bare_camera_question_in_auto_mode_queues_for_review(): void
    {
        $camera = Camera::factory()->create(['source_ref' => 1234, 'status' => 'obscured', 'locally_modified' => false]);

        $this->send($this->payload([$this->fbPost(['text' => 'Has anyone driven past #1234 near the roundabout?'])]))
            ->assertOk()
            ->assertJsonPath('updates.applied', 0)
            ->assertJsonPath('updates.pending', 1);

        $camera->refresh();
        $this->assertSame('obscured', $camera->status->value);
        $this->assertFalse($camera->locally_modified);
    }
}
