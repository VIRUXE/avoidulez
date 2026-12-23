<?php

namespace App\Http\Controllers;

use App\Models\CameraChange;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What has changed on the map, for anyone to read. Never shows who made a change. */
class CameraChangesController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request): View
    {
        $filters = [
            'all' => ['Everything', CameraChange::public()],
            'added' => ['New cameras', CameraChange::added()],
            'removed' => ['Taken off the map', CameraChange::takenOff()],
            'status' => ['Changed', CameraChange::statusChanged()],
        ];
        $show = $request->query('show');
        $show = is_string($show) && isset($filters[$show]) ? $show : 'all';

        return view('changes', [
            'show' => $show,
            'filters' => array_map(fn (array $f) => ['label' => $f[0], 'count' => (clone $f[1])->count()], $filters),
            'changes' => $filters[$show][1]->with('camera.streetViewCheck')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'since' => CameraChange::min('created_at'),
        ]);
    }
}
