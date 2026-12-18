<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class CameraApiController extends Controller
{
    /** Every camera the planner should know about, in one compact document. */
    public function __invoke(Request $request): Response
    {
        $cameras = Camera::forPlanner()
            ->orderBy('id')
            ->get(['id', 'lat', 'lng', 'status', 'raw_status', 'last_observed_at', 'source', 'source_ref', 'updated_at']);

        $newest = $cameras->max('updated_at');

        $body = json_encode([
            'updated_at' => $newest ? Carbon::parse($newest)->utc()->format('Y-m-d\TH:i:s\Z') : null,
            'cameras' => $cameras->map(fn (Camera $c) => [
                'id' => $c->id,
                'lat' => $c->lat,
                'lng' => $c->lng,
                'status' => $c->status->value,
                'raw_status' => $c->raw_status,
                'last_observed_at' => $c->last_observed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                // The juliemaps.co.uk report number, when the camera came from there.
                'source_ref' => $c->source === Camera::SOURCE_JULIEMAPS ? $c->source_ref : null,
            ])->all(),
        ], JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        $response = response($body, 200, ['Content-Type' => 'application/json'])
            ->setEtag(sha1($body))
            ->setPublic();
        $response->isNotModified($request);

        return $response;
    }
}
