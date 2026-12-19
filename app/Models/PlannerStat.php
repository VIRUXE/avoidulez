<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlannerStat extends Model
{
    /** What the planner page may report. */
    public const EVENTS = ['graph_loaded', 'route_clear', 'route_caution', 'route_cameras', 'route_none'];

    public const ROUTE_EVENTS = ['route_clear', 'route_caution', 'route_cameras', 'route_none'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'date', 'count' => 'integer', 'total_ms' => 'integer'];
    }
}
