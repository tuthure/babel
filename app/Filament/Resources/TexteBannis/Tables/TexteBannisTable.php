<?php

declare(strict_types=1);

namespace App\Filament\Resources\TexteBannis\Tables;

use App\Models\TexteBanni;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TexteBannisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('texte')
                    ->label('Texte')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'propose' => 'Proposé',
                        'applique' => 'Appliqué',
                        'suspendu' => 'Suspendu',
                        'rejete' => 'Rejeté',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'applique' => 'danger',
                        'suspendu' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('origine.identifiant')
                    ->label('Origine')
                    ->placeholder('Bibliothèque locale')
                    ->sortable(),
                TextColumn::make('motif')
                    ->label('Motif')
                    ->limit(40)
                    ->placeholder('Non spécifié'),
                TextColumn::make('decide_le')
                    ->label('Décidé le')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('appliquer')
                    ->label('Appliquer')
                    ->icon('heroicon-o-shield-check')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (TexteBanni $record): bool => $record->statut !== 'applique')
                    ->action(function (TexteBanni $record): void {
                        $record->update([
                            'statut' => 'applique',
                            'decide_le' => now(),
                        ]);

                        Notification::make()
                            ->title('Texte banni appliqué')
                            ->success()
                            ->send();
                    }),

                Action::make('suspendre')
                    ->label('Suspendre')
                    ->icon('heroicon-o-pause-circle')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (TexteBanni $record): bool => $record->statut === 'applique')
                    ->action(function (TexteBanni $record): void {
                        $record->update([
                            'statut' => 'suspendu',
                            'decide_le' => now(),
                        ]);

                        Notification::make()
                            ->title('Application du texte banni suspendue')
                            ->warning()
                            ->send();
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
