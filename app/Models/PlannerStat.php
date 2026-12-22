<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlannerStat extends Model
{
    /** What the planner page may report. */
    public const EVENTS = ['graph_loaded', ...self::ROUTE_EVENTS, ...self::PLACE_EVENTS];

    public const ROUTE_EVENTS = ['route_clear', 'route_caution', 'route_cameras', ...self::FAILURE_EVENTS];

    /** Plans that failed, by reason. "route_none" has no reason: it was the only failure counter until 22 December 2026. */
    public const FAILURE_EVENTS = ['fail_from_too_far', 'fail_to_too_far', 'fail_too_far_outside', 'fail_no_route', 'route_none'];

    /** Places turned down before a route could be planned. These are not counted as routes. */
    public const PLACE_EVENTS = ['place_not_found', 'place_outside_area', 'place_search_failed'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'date', 'count' => 'integer', 'total_ms' => 'integer'];
    }
}
