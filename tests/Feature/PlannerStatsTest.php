<?php

namespace Tests\Feature;

use App\Models\PlannerStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlannerStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_planned_route_is_counted_once_per_report(): void
    {
        $this->postJson('/api/stats', ['event' => 'route_clear'])->assertNoContent();
        $this->postJson('/api/stats', ['event' => 'route_clear'])->assertNoContent();
        $this->postJson('/api/stats', ['event' => 'route_cameras'])->assertNoContent();

        $this->assertSame(2, PlannerStat::count());
        $this->assertSame(2, PlannerStat::where('event', 'route_clear')->value('count'));
        $this->assertSame(1, PlannerStat::where('event', 'route_cameras')->value('count'));
    }

    public function test_every_failure_reason_the_planner_sends_is_counted(): void
    {
        preg_match_all("/'((?:fail|place)_[a-z_]+)'/", file_get_contents(resource_path('js/planner/stats.js')), $sent);
        $this->assertCount(7, $sent[1]);

        foreach ($sent[1] as $event) {
            $this->postJson('/api/stats', ['event' => $event])->assertNoContent();
            $this->assertSame(1, PlannerStat::where('event', $event)->value('count'));
        }
    }

    public function test_counts_are_kept_per_day(): void
    {
        $this->travelTo('2026-12-19 23:50:00');
        $this->postJson('/api/stats', ['event' => 'route_clear'])->assertNoContent();
        $this->travelTo('2026-12-20 00:10:00');
        $this->postJson('/api/stats', ['event' => 'route_clear'])->assertNoContent();

        $this->assertSame(['2026-12-19', '2026-12-20'], PlannerStat::orderBy('day')->get()->map(fn ($s) => $s->day->toDateString())->all());
    }

    public function test_road_map_load_time_is_added_up(): void
    {
        $this->postJson('/api/stats', ['event' => 'graph_loaded', 'ms' => 4000])->assertNoContent();
        $this->postJson('/api/stats', ['event' => 'graph_loaded', 'ms' => 2000])->assertNoContent();

        $stat = PlannerStat::where('event', 'graph_loaded')->sole();
        $this->assertSame(2, $stat->count);
        $this->assertSame(6000, $stat->total_ms);
    }

    public function test_unknown_events_and_silly_times_are_refused(): void
    {
        $this->postJson('/api/stats', ['event' => 'anything_else'])->assertUnprocessable();
        $this->postJson('/api/stats', [])->assertUnprocessable();
        $this->postJson('/api/stats', ['event' => 'graph_loaded', 'ms' => -5])->assertUnprocessable();
        $this->postJson('/api/stats', ['event' => 'graph_loaded', 'ms' => 99999999])->assertUnprocessable();

        $this->assertSame(0, PlannerStat::count());
    }

    public function test_nothing_about_the_visitor_or_the_route_is_stored(): void
    {
        $this->assertSame(['id', 'day', 'event', 'count', 'total_ms'], Schema::getColumnListing('planner_stats'));
    }

    public function test_reports_are_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/stats', ['event' => 'route_clear'])->assertNoContent();
        }
        $this->postJson('/api/stats', ['event' => 'route_clear'])->assertTooManyRequests();
    }
}
