<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('pseudo')
                    ->label('Pseudo')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'admin' => 'Admin',
                        'membre' => 'Membre',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'admin' => 'danger',
                        default => 'info',
                    })
                    ->sortable(),
                TextColumn::make('suspendu_le')
                    ->label('Statut')
                    ->formatStateUsing(fn ($state) => $state ? 'Suspendu' : 'Actif')
                    ->badge()
                    ->color(fn ($state) => $state ? 'danger' : 'success')
                    ->sortable(),
                TextColumn::make('derniere_connexion_le')
                    ->label('Dernière connexion le')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Inscrit le')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('suspendre')
                    ->label(fn (User $record): string => $record->estSuspendu() ? 'Réactiver' : 'Suspendre')
                    ->icon(fn (User $record): string => $record->estSuspendu() ? 'heroicon-o-check-circle' : 'heroicon-o-no-symbol')
                    ->color(fn (User $record): string => $record->estSuspendu() ? 'success' : 'danger')
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        if ($record->estSuspendu()) {
                            $record->update(['suspendu_le' => null]);
                            Notification::make()->title('Compte réactivé')->success()->send();
                        } else {
                            $record->update(['suspendu_le' => now()]);
                            Notification::make()->title('Compte suspendu')->warning()->send();
                        }
                    }),
                Action::make('changerRole')
                    ->label(fn (User $record): string => $record->estAdmin() ? 'Passer membre' : 'Passer admin')
                    ->icon('heroicon-o-shield-check')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        $nouveauRole = $record->estAdmin() ? 'membre' : 'admin';
                        $record->update(['role' => $nouveauRole]);
                        Notification::make()->title("Rôle changé en {$nouveauRole}")->success()->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
