<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Direct edits by an admin. Every real change is written to the camera's
 * history and marks the camera so a later re-import leaves it alone.
 */
class CameraEditor
{
    /** Create a camera that did not come from the imported list. */
    public function create(array $values, User $by): Camera
    {
        return DB::transaction(function () use ($values, $by) {
            $camera = new Camera(['source' => Camera::SOURCE_COMMUNITY]);
            $camera->fill(Arr::only($values, Camera::EDITABLE));
            $camera->locally_modified = true;
            $camera->last_observed_at = now();
            $camera->save();

            $this->record($camera, null, $by);

            return $camera;
        });
    }

    /** @return bool whether anything changed */
    public function update(Camera $camera, array $values, User $by): bool
    {
        return DB::transaction(function () use ($camera, $values, $by) {
            $before = $camera->editableSnapshot();
            $camera->fill(Arr::only($values, Camera::EDITABLE));
            $camera->forgetImportedWordingIfStatusChanged();

            if ($camera->editableSnapshot() == $before) {
                $camera->syncOriginal();

                return false;
            }

            $camera->locally_modified = true;
            $camera->save();
            $this->record($camera, $before, $by);

            return true;
        });
    }

    private function record(Camera $camera, ?array $before, User $by): void
    {
        CameraChange::create([
            'camera_id' => $camera->id,
            'user_id' => $by->id,
            'before' => $before,
            'after' => $camera->editableSnapshot(),
        ]);
    }
}
