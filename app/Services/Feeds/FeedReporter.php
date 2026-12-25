<?php

namespace App\Services\Feeds;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraSubmission;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\User;
use App\Services\Submissions\SubmissionReviewer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Takes what the scanner saw in the feeds and turns it
 * into camera updates.
 *
 * Every post and comment is kept by its Facebook id, so a rescan of the same
 * text changes nothing and a new comment is read on its own. Each mention the
 * parser finds becomes a report: applied straight away when it is unambiguous
 * (a camera we know, or coordinates), queued for review when it is not.
 */
class FeedReporter
{
    private const SUMMARY_ITEMS_MAX = 60;

    public function __construct(
        private FeedUpdateParser $parser,
        private SubmissionReviewer $reviewer,
    ) {}

    /**
     * @param  array  $payload  the validated request body
     * @param  string|null  $mode  auto | apply | review; null uses the config
     * @return array the summary the extension shows
     */
    public function report(array $payload, ?string $mode = null): array
    {
        $mode = $mode ?? config('feeds.mode', 'auto');
        $user = $this->feedUser();

        $summary = [
            'posts' => ['new' => 0, 'seen' => 0],
            'comments' => ['new' => 0, 'seen' => 0],
            'updates' => ['applied' => 0, 'pending' => 0, 'skipped' => 0],
            'items' => [],
            'items_truncated' => false,
        ];

        // What the last report for each camera said, so one scan does not
        // queue the same change twice.
        $lastReport = [];

        foreach ($payload['posts'] ?? [] as $postData) {
            DB::transaction(function () use ($postData, $user, $mode, &$summary, &$lastReport) {
                $this->reportPost($postData, $user, $mode, $summary, $lastReport);
            });
        }

        return $summary;
    }

    /**
     * @param  array  $data  one post from the payload
     * @param  array  $summary  passed by reference; counts go up as posts go in
     */
    private function reportPost(array $data, User $user, string $mode, array &$summary, array &$lastReport): void
    {
        $post = FeedPost::query()->firstOrNew(['fb_post_id' => $data['fb_id']]);
        $isNew = ! $post->exists;
        $bodyChanged = $post->exists && $post->body_hash !== hash('sha256', $data['text']);

        $post->fill([
            'permalink' => $data['permalink'] ?? $post->permalink,
            'author' => $data['author'] ?? $post->author,
            'posted_at' => $this->date($data['posted_at'] ?? null) ?? $post->posted_at,
            'body' => $data['text'],
            'body_hash' => hash('sha256', $data['text']),
            'comment_count' => max($post->comment_count ?? 0, count($data['comments'] ?? [])),
            'photos' => $data['photos'] ?? $post->photos,
            'last_scanned_at' => now(),
        ]);

        // Text worth reading again: a new or edited post, and any comment we
        // have not parsed before.
        $units = [];
        if ($isNew || $bodyChanged) {
            $post->parsed_at = now();
            $units[] = ['kind' => 'post', 'fb_id' => $data['fb_id'], 'text' => $data['text'], 'date' => $post->posted_at, 'permalink' => $post->permalink];
        }

        $post->save();

        $isNew ? $summary['posts']['new']++ : $summary['posts']['seen']++;

        // Comments usually talk about the camera their post is about. When
        // the post names exactly one camera and a comment names none, the
        // comment speaks for that camera.
        $postRefs = collect($this->parser->parse($data['text'], $post->posted_at))
            ->pluck('ref')
            ->filter()
            ->unique()
            ->values();
        $inheritedRef = $postRefs->count() === 1 ? $postRefs->first() : null;

        foreach ($data['comments'] ?? [] as $commentData) {
            $comment = FeedComment::query()->firstOrNew(['fb_comment_id' => $commentData['fb_id']]);
            $commentNew = ! $comment->exists;
            $commentChanged = $comment->exists && $comment->body_hash !== hash('sha256', $commentData['text']);

            $comment->fill([
                'feed_post_id' => $post->id,
                'author' => $commentData['author'] ?? $comment->author,
                'posted_at' => $this->date($commentData['posted_at'] ?? null) ?? $comment->posted_at,
                'body' => $commentData['text'],
                'body_hash' => hash('sha256', $commentData['text']),
            ]);
            if ($commentNew || $commentChanged || $comment->parsed_at === null) {
                $comment->parsed_at = null; // parsed below, after the mentions
            }
            $comment->save();

            $commentNew ? $summary['comments']['new']++ : $summary['comments']['seen']++;

            if ($commentNew || $commentChanged || $comment->parsed_at === null) {
                $units[] = ['kind' => 'comment', 'fb_id' => $commentData['fb_id'], 'text' => $commentData['text'], 'date' => $comment->posted_at, 'permalink' => $post->permalink];
            }
        }

        foreach ($units as $unit) {
            $inherited = $unit['kind'] === 'comment' ? $inheritedRef : null;
            foreach ($this->parser->parse($unit['text'], $unit['date']) as $mention) {
                $this->recordMention($mention, $unit, $user, $mode, $summary, $lastReport, $inherited);
            }
            if ($unit['kind'] === 'comment') {
                FeedComment::query()->where('fb_comment_id', $unit['fb_id'])->update(['parsed_at' => now()]);
            }
        }
    }

    /**
     * Turn one mention into a report: applied when it can be, queued when it
     * needs a person, or skipped when it says nothing new.
     */
    private function recordMention(FeedMention $mention, array $unit, User $user, string $mode, array &$summary, array &$lastReport, ?int $inheritedRef = null): void
    {
        // A comment that names no camera of its own may speak for the
        // camera its post is about.
        $ref = $mention->ref ?? ($mention->lat === null ? $inheritedRef : null);

        $camera = $ref === null ? null : Camera::query()
            ->where('source', Camera::SOURCE_JULIEMAPS)
            ->where('source_ref', $ref)
            ->first();

        $proposed = [];
        if ($mention->status !== null) {
            $proposed['status'] = $mention->status->value;
        }
        if ($mention->lat !== null && $mention->lng !== null) {
            $proposed['lat'] = round($mention->lat, 6);
            $proposed['lng'] = round($mention->lng, 6);
        }

        // A mention with no camera number and no position has nothing to
        // attach to: the words stay on the post, but there is no camera
        // to update.
        if ($ref === null && $mention->lat === null) {
            $this->count($summary, 'skipped');

            return;
        }

        $note = $mention->excerpt;
        if ($ref !== null && $camera === null) {
            $note = "Camera #{$ref} is not in our list yet. {$note}";
        }

        $observed = $mention->observedAt ?? $unit['date'] ?? now();
        if ($observed->isFuture()) {
            $observed = now();
        }

        // The same camera reported twice in one scan with the same words says
        // nothing new.
        $key = $camera?->id ?? 'pos:'.($proposed['lat'] ?? '?').','.($proposed['lng'] ?? '?');
        if (isset($lastReport[$key])
            && $lastReport[$key]['proposed'] == $proposed
            && $lastReport[$key]['observed'] === $observed->toDateString()) {
            $this->count($summary, 'skipped');

            return;
        }
        $lastReport[$key] = ['proposed' => $proposed, 'observed' => $observed->toDateString()];

        // A camera without a status is reported as unknown rather than left empty.
        if ($camera === null && ! isset($proposed['status'])) {
            $proposed['status'] = CameraStatus::Unknown->value;
        }

        $submission = CameraSubmission::create([
            'user_id' => $user->id,
            // New only when the camera is not in the list and the text gives
            // a position to place it at; an unknown camera number waits as an
            // update with no camera yet, for an admin to link or reject.
            'type' => $camera === null && $mention->lat !== null
                ? CameraSubmission::TYPE_NEW
                : CameraSubmission::TYPE_UPDATE,
            'camera_id' => $camera?->id,
            'proposed' => $proposed,
            'note' => mb_substr($note, 0, CameraSubmission::NOTE_MAX),
            'observed_at' => $observed->toDateString(),
            'origin' => [
                'post' => $unit['kind'] === 'post' ? $unit['fb_id'] : null,
                'comment' => $unit['kind'] === 'comment' ? $unit['fb_id'] : null,
                'permalink' => $unit['permalink'],
            ],
        ]);

        // Apply when the mode says so and the mention is unambiguous: a camera
        // we know with an actual update (or explicit "still there" sighting),
        // or a position to place a new one on. An unknown camera number or a
        // bare mention with no state waits for a person.
        $canApply = ($mode === 'apply' || ($mode === 'auto' && ($proposed !== [] || $mention->confirmedSeen)))
            && ($camera !== null || isset($proposed['lat']));

        if ($canApply) {
            $this->reviewer->approve($submission, $user);
            $this->count($summary, 'applied');
        } else {
            $this->count($summary, 'pending');
        }

        if (count($summary['items']) < self::SUMMARY_ITEMS_MAX) {
            $summary['items'][] = [
                'kind' => $canApply ? 'applied' : 'pending',
                'ref' => $mention->ref,
                'camera_id' => $submission->camera_id,
                'status' => $proposed['status'] ?? null,
                'lat' => $proposed['lat'] ?? null,
                'lng' => $proposed['lng'] ?? null,
                'from' => $unit['kind'],
                'text' => $mention->excerpt,
            ];
        } else {
            $summary['items_truncated'] = true;
        }
    }

    private function count(array &$summary, string $bucket): void
    {
        $summary['updates'][$bucket]++;
    }

    /** The account the extension's reports arrive under. */
    private function feedUser(): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => config('feeds.user_email')],
            ['name' => config('feeds.user_name')],
        );

        if ($user->role !== User::ROLE_ADMIN) {
            $user->forceFill(['role' => User::ROLE_ADMIN])->save();
        }

        return $user;
    }

    private function date(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
