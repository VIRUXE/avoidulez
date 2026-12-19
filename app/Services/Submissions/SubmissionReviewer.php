<?php

namespace App\Services\Submissions;

use App\Enums\CameraStatus;
use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\CameraSubmission;
use App\Models\User;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The only place a submission turns into a change to the camera list.
 * Both actions throw DomainException, with a message fit to show an admin,
 * when the review is not allowed.
 */
class SubmissionReviewer
{
    public function approve(CameraSubmission $submission, User $admin, ?string $note = null): Camera
    {
        return DB::transaction(function () use ($submission, $admin, $note) {
            $submission = $this->lockPending($submission, $admin);
            $proposed = Arr::only($submission->proposed ?? [], Camera::EDITABLE);

            if ($submission->type === CameraSubmission::TYPE_NEW) {
                $before = null;
                $camera = new Camera(['source' => Camera::SOURCE_COMMUNITY]);
            } else {
                $camera = Camera::whereKey($submission->camera_id)->lockForUpdate()->first();
                if (! $camera) {
                    throw new DomainException('The camera this update is for no longer exists. Reject it instead.');
                }
                if ($camera->status === CameraStatus::Removed) {
                    throw new DomainException('This camera has been removed since the update was sent. Reject it instead.');
                }
                $before = $camera->editableSnapshot();
            }

            $camera->fill($proposed);
            $camera->forgetImportedWordingIfStatusChanged();
            $camera->locally_modified = true;
            // The report says how the camera was when it was seen: on the day it was sent,
            // unless it gives the date of a picture. Never move the date back.
            $seen = $submission->observed_at ?? $submission->created_at ?? now();
            if (! $camera->last_observed_at || $seen->gt($camera->last_observed_at)) {
                $camera->last_observed_at = $seen;
            }
            $camera->save();

            CameraChange::create([
                'camera_id' => $camera->id,
                'user_id' => $submission->user_id,
                'submission_id' => $submission->id,
                'before' => $before,
                'after' => $camera->editableSnapshot(),
            ]);

            $this->close($submission, CameraSubmission::APPROVED, $admin, $note, $camera->id);

            return $camera;
        });
    }

    public function reject(CameraSubmission $submission, User $admin, string $note): void
    {
        if (trim($note) === '') {
            throw new DomainException('Give a reason so the person who sent it knows why.');
        }

        DB::transaction(function () use ($submission, $admin, $note) {
            $this->close($this->lockPending($submission, $admin), CameraSubmission::REJECTED, $admin, trim($note));
        });
    }

    /** Re-read the row under a lock so two admins cannot both review it. */
    private function lockPending(CameraSubmission $submission, User $admin): CameraSubmission
    {
        if (! $admin->isAdmin()) {
            throw new DomainException('Only an admin can review submissions.');
        }

        $fresh = CameraSubmission::whereKey($submission->getKey())->lockForUpdate()->first();
        if (! $fresh || ! $fresh->isPending()) {
            throw new DomainException('This submission has already been reviewed.');
        }

        return $fresh;
    }

    private function close(CameraSubmission $submission, string $state, User $admin, ?string $note, ?int $cameraId = null): void
    {
        $submission->forceFill([
            'state' => $state,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_note' => $note,
            'camera_id' => $cameraId ?? $submission->camera_id,
        ])->save();
    }
}
