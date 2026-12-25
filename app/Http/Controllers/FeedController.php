<?php

namespace App\Http\Controllers;

use App\Services\Feeds\FeedReporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The door the scanner knocks on. It posts
 * what it found in the feeds; this checks the token, validates the shape and
 * answers with the summary the extension shows its owner.
 */
class FeedController extends Controller
{
    public function __invoke(Request $request, FeedReporter $reporter): JsonResponse
    {
        $configured = (string) config('feeds.token', '');

        if ($configured === '') {
            return response()->json([
                'message' => 'The feeds endpoint is not configured on this site: FEED_TOKEN is empty.',
            ], 503);
        }

        $presented = (string) $request->header('X-Feed-Token', '');
        if ($presented === '') {
            $auth = (string) $request->header('Authorization', '');
            if (str_starts_with($auth, 'Bearer ')) {
                $presented = substr($auth, 7);
            }
        }

        if (! hash_equals($configured, $presented)) {
            return response()->json(['message' => 'That token is not recognised.'], 401);
        }

        $data = $request->validate([
            'mode' => ['sometimes', Rule::in(['auto', 'apply', 'review'])],
            'scanned_at' => ['nullable', 'date'],
            'posts' => ['present', 'array', 'max:25'],
            'posts.*.fb_id' => ['required', 'string', 'max:40'],
            'posts.*.permalink' => ['nullable', 'url', 'max:1000'],
            'posts.*.author' => ['nullable', 'string', 'max:120'],
            'posts.*.posted_at' => ['nullable', 'date'],
            'posts.*.text' => ['present', 'string', 'max:20000'],
            'posts.*.photos' => ['nullable', 'array', 'max:6'],
            'posts.*.photos.*' => ['string', 'max:2048'],
            'posts.*.comments' => ['nullable', 'array', 'max:200'],
            'posts.*.comments.*.fb_id' => ['required', 'string', 'max:60'],
            'posts.*.comments.*.author' => ['nullable', 'string', 'max:120'],
            'posts.*.comments.*.posted_at' => ['nullable', 'date'],
            'posts.*.comments.*.text' => ['present', 'string', 'max:5000'],
            'posts.*.comments.*.photos' => ['nullable', 'array', 'max:6'],
            'posts.*.comments.*.photos.*' => ['string', 'max:2048'],
        ]);

        return response()->json($reporter->report($data, $data['mode'] ?? null));
    }
}
