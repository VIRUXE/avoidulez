<?php

namespace App\Filament\Resources\CameraSubmissions;

use App\Filament\Resources\CameraSubmissions\Pages\ListCameraSubmissions;
use App\Models\CameraSubmission;
use App\Services\Submissions\SubmissionReviewer;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CameraSubmissionResource extends Resource
{
    protected static ?string $model = CameraSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $navigationLabel = 'Submissions';

    protected static ?string $modelLabel = 'submission';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $pending = CameraSubmission::where('state', CameraSubmission::PENDING)->count();

        return $pending ? (string) $pending : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'camera', 'reviewer']))
            ->defaultSort('created_at', 'asc')
            ->columns([
                TextColumn::make('created_at')->label('Sent')->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('user.name')->label('From')->searchable(),
                TextColumn::make('type')
                    ->formatStateUsing(fn (CameraSubmission $record) => $record->type === CameraSubmission::TYPE_NEW
                        ? 'New camera'
                        : 'Update to #'.$record->camera_id),
                TextColumn::make('current')->label('Now')
                    ->state(fn (CameraSubmission $record) => self::describe(
                        $record->type === CameraSubmission::TYPE_UPDATE && $record->camera
                            ? array_intersect_key($record->camera->editableSnapshot(), $record->proposed ?? [])
                            : [],
                    ))
                    ->placeholder('—')->listWithLineBreaks(),
                TextColumn::make('proposed')->label('Proposed')
                    ->state(fn (CameraSubmission $record) => $record->type === CameraSubmission::TYPE_UPDATE && ! $record->proposed
                        ? ['Seen as recorded']
                        : self::describe($record->proposed ?? []))
                    ->listWithLineBreaks(),
                TextColumn::make('observed_at')->label('Image date')->date('F Y')->placeholder('Seen that day'),
                TextColumn::make('note')->wrap()->limit(160)->placeholder('—'),
                TextColumn::make('origin')->label('Group post')
                    ->state(fn (CameraSubmission $record) => ($record->origin ?? null) ? 'From the group' : null)
                    ->url(fn (CameraSubmission $record) => ($record->origin['permalink'] ?? null))
                    ->openUrlInNewTab()
                    ->placeholder('—'),
                TextColumn::make('state')->badge()->color(fn (string $state) => match ($state) {
                    CameraSubmission::APPROVED => 'success',
                    CameraSubmission::REJECTED => 'danger',
                    default => 'warning',
                }),
                TextColumn::make('review_note')->label('Reviewer note')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reviewer.name')->label('Reviewed by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->options([
                        CameraSubmission::PENDING => 'Pending',
                        CameraSubmission::APPROVED => 'Approved',
                        CameraSubmission::REJECTED => 'Rejected',
                    ])
                    ->default(CameraSubmission::PENDING),
                SelectFilter::make('user_id')->label('From')->relationship('user', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('map')
                    ->label('Map')
                    ->icon(Heroicon::OutlinedMapPin)
                    ->color('gray')
                    ->modalHeading('Where it is')
                    ->modalContent(fn (CameraSubmission $record) => view('filament.submission-map', ['submission' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (CameraSubmission $record) => $record->isPending())
                    ->modalHeading('Approve this submission?')
                    ->modalDescription('The camera list changes straight away.')
                    ->schema([
                        Textarea::make('review_note')->label('Note to the sender (optional)')->maxLength(1000),
                    ])
                    ->action(function (CameraSubmission $record, array $data) {
                        self::review(fn () => app(SubmissionReviewer::class)
                            ->approve($record, auth()->user(), $data['review_note'] ?? null), 'Approved');
                    }),
                Action::make('reject')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (CameraSubmission $record) => $record->isPending())
                    ->modalHeading('Reject this submission?')
                    ->schema([
                        Textarea::make('review_note')->label('Reason, shown to the sender')->required()->maxLength(1000),
                    ])
                    ->action(function (CameraSubmission $record, array $data) {
                        self::review(fn () => app(SubmissionReviewer::class)
                            ->reject($record, auth()->user(), $data['review_note']), 'Rejected');
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCameraSubmissions::route('/')];
    }

    /** Run a review and turn a refusal into a message instead of an error page. */
    private static function review(callable $review, string $done): void
    {
        try {
            $review();
            Notification::make()->title($done)->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title('Not done')->body($e->getMessage())->danger()->send();
        }
    }

    /** @return list<string> one "field: value" line per entry */
    private static function describe(array $values): array
    {
        $lines = [];
        foreach ($values as $field => $value) {
            $lines[] = $field.': '.($value ?? '—');
        }

        return $lines;
    }
}
