<?php

namespace App\Http\Controllers;

use App\Models\PlannerStat;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlannerStatController extends Controller
{
    /** Adds one to today's counter for something the planner page did. */
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'event' => ['required', 'string', Rule::in(PlannerStat::EVENTS)],
            'ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
        ]);
        $ms = (int) ($data['ms'] ?? 0);

        DB::table('planner_stats')->upsert(
            [['day' => now()->toDateString(), 'event' => $data['event'], 'count' => 1, 'total_ms' => $ms]],
            ['day', 'event'],
            ['count' => DB::raw('`count` + 1'), 'total_ms' => DB::raw('`total_ms` + '.$ms)],
        );

        return response()->noContent();
    }
}
