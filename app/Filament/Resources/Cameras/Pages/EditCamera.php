<?php

namespace App\Filament\Resources\Cameras\Pages;

use App\Filament\Resources\Cameras\CameraResource;
use App\Services\Cameras\CameraEditor;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCamera extends EditRecord
{
    protected static string $resource = CameraResource::class;

    /** Save through the editor so the change is recorded in the camera's history. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(CameraEditor::class)->update($record, $data, auth()->user());

        return $record;
    }

    protected function getRedirectUrl(): ?string
    {
        return CameraResource::getUrl('index');
    }
}
