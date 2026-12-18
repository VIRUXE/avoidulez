<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\CameraSubmissions\CameraSubmissionResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 3;

    // People create their own accounts by signing in.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $isSelf = fn (User $record) => $record->is(auth()->user());

        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('submissions'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->placeholder('No email'),
                TextColumn::make('role')->badge()->color(fn (string $state) => $state === User::ROLE_ADMIN ? 'success' : 'gray'),
                IconColumn::make('banned_at')->label('Banned')->boolean()
                    ->state(fn (User $record) => $record->isBanned())
                    ->trueColor('danger')->falseColor('gray'),
                TextColumn::make('submissions_count')->label('Submissions')->sortable(),
                TextColumn::make('created_at')->label('Joined')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->options([User::ROLE_USER => 'User', User::ROLE_ADMIN => 'Admin']),
                TernaryFilter::make('banned_at')->label('Banned')->nullable(),
            ])
            ->recordActions([
                Action::make('submissions')
                    ->icon(Heroicon::OutlinedInboxArrowDown)
                    ->color('gray')
                    ->url(fn (User $record) => CameraSubmissionResource::getUrl('index', [
                        'filters' => ['user_id' => ['value' => $record->id], 'state' => ['value' => null]],
                    ])),
                Action::make('makeAdmin')
                    ->label('Make admin')
                    ->visible(fn (User $record) => ! $record->isAdmin())
                    ->requiresConfirmation()
                    ->action(fn (User $record) => $record->forceFill(['role' => User::ROLE_ADMIN])->save()),
                Action::make('removeAdmin')
                    ->label('Remove admin')
                    ->color('warning')
                    ->visible(fn (User $record) => $record->isAdmin() && ! $isSelf($record))
                    ->requiresConfirmation()
                    ->action(fn (User $record) => $record->forceFill(['role' => User::ROLE_USER])->save()),
                Action::make('ban')
                    ->color('danger')
                    ->visible(fn (User $record) => ! $record->isBanned() && ! $isSelf($record))
                    ->requiresConfirmation()
                    ->modalDescription('They can still sign in and plan routes, but cannot send camera reports.')
                    ->action(fn (User $record) => $record->forceFill(['banned_at' => now()])->save()),
                Action::make('unban')
                    ->visible(fn (User $record) => $record->isBanned())
                    ->requiresConfirmation()
                    ->action(fn (User $record) => $record->forceFill(['banned_at' => null])->save()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
