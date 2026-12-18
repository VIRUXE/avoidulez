<?php

namespace App\Filament\Widgets;

use App\Enums\CameraStatus;
use App\Filament\Resources\CameraSubmissions\CameraSubmissionResource;
use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    // Render with the page, so the numbers are there on first paint.
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $byStatus = Camera::forPlanner()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $count = fn (CameraStatus $s) => (int) ($byStatus[$s->value] ?? 0);
        $lastChange = CameraChange::max('created_at');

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
            Stat::make('Last camera change', $lastChange ? \Illuminate\Support\Carbon::parse($lastChange)->format('j M Y') : 'None yet'),
        ];
    }
}
