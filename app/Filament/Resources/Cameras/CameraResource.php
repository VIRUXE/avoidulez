<?php

namespace App\Filament\Resources\Cameras;

use App\Enums\CameraStatus;
use App\Filament\Resources\Cameras\Pages\CreateCamera;
use App\Filament\Resources\Cameras\Pages\EditCamera;
use App\Filament\Resources\Cameras\Pages\ListCameras;
use App\Models\Camera;
use App\Models\StreetViewCheck;
use App\Services\Cameras\CameraEditor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CameraResource extends Resource
{
    protected static ?string $model = Camera::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        [$minLng, $minLat, $maxLng, $maxLat] = config('cameras.bbox');

        return $schema->components([
            TextInput::make('lat')->label('Latitude')->required()->numeric()->minValue($minLat)->maxValue($maxLat)
                ->helperText('Right-click a spot in Google Maps to copy its coordinates.'),
            TextInput::make('lng')->label('Longitude')->required()->numeric()->minValue($minLng)->maxValue($maxLng),
            Select::make('status')->required()->native(false)
                ->options(collect(CameraStatus::cases())->mapWithKeys(fn (CameraStatus $s) => [$s->value => $s->label()]))
                ->helperText('Live and Unknown are always avoided. Obscured and Destroyed are routed past with a caution. Removed disappears from the map.'),
            Select::make('mount')->native(false)
                ->options(['traf' => 'Traffic lights', 'pole' => 'Own pole', 'high' => 'High mast or gantry', 'other' => 'Other']),
            TextInput::make('bearing')->label('Facing (compass bearing)')->integer()->minValue(0)->maxValue(359),
            Section::make('Street View check')
                ->description('What was seen in Street View. It does not change the status above.')
                ->hiddenOn('create')
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('streetViewCheck.result')->label('Result')->badge()->placeholder('Not checked yet')
                        ->formatStateUsing(fn (string $state) => StreetViewCheck::RESULTS[$state] ?? $state)
                        ->color(fn (?string $state) => self::resultColor($state)),
                    TextEntry::make('streetViewCheck.checked_at')->label('Checked')->dateTime('j M Y, H:i')->placeholder('—'),
                    TextEntry::make('streetViewLink')->label('See for yourself')
                        ->state('Open this view in Street View')
                        ->url(fn (Camera $record) => $record->streetViewUrl())->openUrlInNewTab(),
                    TextEntry::make('streetViewState')->label('Current state')
                        ->state(fn (Camera $record) => $record->streetViewState())->columnSpanFull(),
                    ViewEntry::make('streetViewViewer')->hiddenLabel()->view('filament.street-view')->columnSpanFull(),
                ]),
        ]);
    }

    private static function resultColor(?string $result): string
    {
        return match ($result) {
            'camera_seen' => 'success',
            'pole_cut', 'no_camera' => 'danger',
            'unclear' => 'warning',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('streetViewCheck')
                ->select('cameras.*')
                // The later of the last edit and the last Street View check.
                ->selectRaw('coalesce((select s.checked_at from street_view_checks s where s.camera_id = cameras.id and s.checked_at > cameras.updated_at), cameras.updated_at) as changed_at'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('changed_at')->orderByDesc('cameras.id'))
            ->columns([
                TextColumn::make('id')->sortable()->searchable(),
                TextColumn::make('source_ref')->label('Juliemaps #')->sortable()->searchable()->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (CameraStatus $state) => $state->label())
                    ->color(fn (CameraStatus $state) => match ($state) {
                        CameraStatus::Live => 'danger',
                        CameraStatus::Unknown => 'warning',
                        CameraStatus::Removed => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('streetViewCheck.result')->label('Street View check')->badge()->placeholder('Not checked')
                    ->formatStateUsing(fn (string $state) => StreetViewCheck::RESULTS[$state] ?? $state)
                    ->color(fn (?string $state) => self::resultColor($state))
                    ->url(fn (Camera $record) => $record->streetViewCheck?->result ? $record->streetViewUrl() : null)
                    ->openUrlInNewTab(),
                TextColumn::make('streetViewState')->label('Current state')->wrap()->size('sm')
                    ->state(fn (Camera $record) => $record->streetViewState()),
                TextColumn::make('streetViewCheck.checked_at')->label('Checked')->date('j M Y')->sortable()->placeholder('—'),
                TextColumn::make('changed_at')->label('Last changed')->dateTime('j M Y, H:i')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('changed_at', $direction)),
                TextColumn::make('raw_status')->label('Reported as')->placeholder('—')->toggleable(),
                TextColumn::make('zone_code')->label('Zone')->placeholder('—')->sortable(),
                TextColumn::make('borough')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('last_observed_at')->label('Last seen')->date('j M Y')->sortable()->placeholder('—'),
                IconColumn::make('locally_modified')->label('Edited here')->boolean(),
                TextColumn::make('lat')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lng')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(CameraStatus::cases())->mapWithKeys(fn (CameraStatus $s) => [$s->value => $s->label()])),
                SelectFilter::make('street_view')->label('Street View check')
                    ->options(StreetViewCheck::RESULTS + ['none' => 'Not checked yet'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereDoesntHave('streetViewCheck', fn (Builder $q) => $q->whereNotNull('result')),
                        default => $query->whereHas('streetViewCheck', fn (Builder $q) => $q->where('result', $data['value'])),
                    }),
                SelectFilter::make('zone_code')->label('Zone')
                    ->options(['exp' => 'exp', 'exb' => 'exb', 'inn' => 'inn', 'inb' => 'inb', 'cen' => 'cen', 'lez' => 'lez']),
                SelectFilter::make('source')->options([Camera::SOURCE_JULIEMAPS => 'Juliemaps', Camera::SOURCE_COMMUNITY => 'Community']),
                TernaryFilter::make('locally_modified')->label('Edited here'),
            ])
            ->recordActions([
                Action::make('history')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('gray')
                    ->modalHeading(fn (Camera $record) => "History of camera #{$record->id}")
                    ->modalContent(fn (Camera $record) => view('filament.camera-history', [
                        'changes' => $record->history()->with('user')->latest('id')->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('streetView')
                    ->label('Street View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (Camera $record) => $record->streetViewUrl())
                    ->openUrlInNewTab(),
                EditAction::make(),
                Action::make('markRemoved')
                    ->label('Mark removed')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (Camera $record) => $record->status !== CameraStatus::Removed)
                    ->requiresConfirmation()
                    ->modalDescription('The camera disappears from the map and routes stop avoiding it. It stays here and can be changed back.')
                    ->action(function (Camera $record) {
                        app(CameraEditor::class)->update($record, ['status' => CameraStatus::Removed->value], auth()->user());
                        Notification::make()->title('Camera marked removed')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCameras::route('/'),
            'create' => CreateCamera::route('/create'),
            'edit' => EditCamera::route('/{record}/edit'),
        ];
    }
}
