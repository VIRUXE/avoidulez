<?php

namespace App\Filament\Widgets;

use App\Enums\CameraStatus;
use App\Filament\Resources\CameraSubmissions\CameraSubmissionResource;
use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\PlannerStat;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class StatsOverview extends StatsOverviewWidget
{
    // Render with the page, so the numbers are there on first paint.
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $byStatus = Camera::forPlanner()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $count = fn (CameraStatus $s) => (int) ($byStatus[$s->value] ?? 0);
        $lastChange = CameraChange::max('created_at');
        $week = PlannerStat::where('day', '>=', now()->subDays(6)->toDateString())
            ->selectRaw('event, sum(`count`) as n, sum(total_ms) as ms')->groupBy('event')->get()->keyBy('event');
        $n = fn (string $event) => (int) ($week[$event]->n ?? 0);
        $routes = array_sum(array_map($n, PlannerStat::ROUTE_EVENTS));
        $failed = array_sum(array_map($n, PlannerStat::FAILURE_EVENTS));
        $refused = array_sum(array_map($n, PlannerStat::PLACE_EVENTS));
        $loads = $n('graph_loaded');

        return [
            Stat::make('Pending submissions', CameraSubmission::where('state', CameraSubmission::PENDING)->count())
                ->url(CameraSubmissionResource::getUrl('index')),
            Stat::make('Cameras', $byStatus->sum())
                ->description(sprintf(
                    '%d live, %d unknown, %d obscured, %d destroyed',
                    $count(CameraStatus::Live), $count(CameraStatus::Unknown),
                    $count(CameraStatus::Obscured), $count(CameraStatus::Destroyed),
                )),
            Stat::make('Users', User::count())
                ->description(User::whereNotNull('banned_at')->count().' banned'),
            Stat::make('Routes planned, last 7 days', $routes)
                ->description(sprintf(
                    '%d camera-free, %d past disabled cameras, %d past working cameras, %d failed',
                    $n('route_clear'), $n('route_caution'), $n('route_cameras'), $failed,
                )),
            Stat::make('Failed routes, last 7 days', $failed)
                ->description(sprintf(
                    '%d start too far from a road, %d destination too far from a road, %d too far outside London, %d no way through, %d reason not recorded',
                    $n('fail_from_too_far'), $n('fail_to_too_far'), $n('fail_too_far_outside'),
                    $n('fail_no_route'), $n('route_none'),
                )),
            Stat::make('Places not accepted, last 7 days', $refused)
                ->description(sprintf(
                    '%d not found, %d too far from London, %d place search not working',
                    $n('place_not_found'), $n('place_outside_area'), $n('place_search_failed'),
                )),
            Stat::make('Road map load, last 7 days', $loads ? number_format($week['graph_loaded']->ms / $loads / 1000, 1).' s' : 'No loads yet')
                ->description($loads ? "average over {$loads} loads" : null),
            Stat::make('Last camera change', $lastChange ? Carbon::parse($lastChange)->format('j M Y') : 'None yet'),
        ];
    }
}
