<?php

namespace App\Filament\Resources\Cameras\Pages;

use App\Filament\Resources\Cameras\CameraResource;
use App\Services\Cameras\CameraEditor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCamera extends CreateRecord
{
    protected static string $resource = CameraResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(CameraEditor::class)->create($data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return CameraResource::getUrl('index');
    }
}
