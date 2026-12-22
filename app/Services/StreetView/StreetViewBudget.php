<?php

namespace App\Services\StreetView;

use Illuminate\Support\Facades\DB;

/** Counts billable image requests and refuses any past the monthly limit. */
class StreetViewBudget
{
    /** Google's free allowance is 10,000 a month; no setting may go past this. */
    private const CEILING = 9000;

    private function limit(): int
    {
        return min(self::CEILING, (int) config('services.street_view.monthly_images'));
    }

    /** Google bills by calendar month in Pacific time. */
    public function month(): string
    {
        return now('America/Los_Angeles')->format('Y-m');
    }

    public function used(): int
    {
        return (int) DB::table('street_view_usage')->where('month', $this->month())->value('images');
    }

    public function remaining(): int
    {
        return max(0, $this->limit() - $this->used());
    }

    /** Take one image from this month's allowance before asking for it. False when none are left. */
    public function take(): bool
    {
        $month = $this->month();
        DB::table('street_view_usage')->insertOrIgnore(['month' => $month, 'images' => 0]);

        // One statement, so two runs at once cannot both take the last image.
        return DB::table('street_view_usage')
            ->where('month', $month)
            ->where('images', '<', $this->limit())
            ->increment('images') === 1;
    }
}
