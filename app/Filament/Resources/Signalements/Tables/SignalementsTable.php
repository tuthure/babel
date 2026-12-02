<?php

declare(strict_types=1);

namespace App\Filament\Resources\Signalements\Tables;

use App\Models\Signalement;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SignalementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('type_cible')
                    ->label('Type de cible')
                    ->state(function (Signalement $record): string {
                        if ($record->annotation_id !== null) {
                            return 'Annotation #'.$record->annotation_id;
                        }
                        if ($record->collection_id !== null) {
                            return 'Collection #'.$record->collection_id;
                        }
                        if ($record->lien_court_id !== null) {
                            return 'Lien court ('.($record->lienCourt?->slug ?? $record->lien_court_id).')';
                        }

                        return 'Inconnue';
                    })
                    ->badge()
                    ->color('info'),
                TextColumn::make('motif')
                    ->label('Motif')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'en_attente' => 'En attente',
                        'traite' => 'Traité',
                        'rejete' => 'Rejeté',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'en_attente' => 'warning',
                        'traite' => 'success',
                        'rejete' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('auteur.pseudo')
                    ->label('Signalé par')
                    ->placeholder('Visiteur anonyme'),
                TextColumn::make('created_at')
                    ->label('Reçu le')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('masquerContenu')
                    ->label('Masquer contenu & Traiter')
                    ->icon('heroicon-o-eye-slash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Signalement $record): bool => $record->statut === 'en_attente')
                    ->action(function (Signalement $record): void {
                        if ($record->annotation !== null) {
                            $record->annotation->update(['masque_le' => now()]);
                        }
                        if ($record->collection !== null) {
                            $record->collection->update(['masque_le' => now()]);
                        }
                        if ($record->lienCourt !== null) {
                            $record->lienCourt->update(['masque_le' => now()]);
                        }

                        $record->update([
                            'statut' => 'traite',
                            'traite_par_id' => auth()->id(),
                            'traite_le' => now(),
                        ]);

                        Notification::make()
                            ->title('Contenu masqué et signalement marqué comme traité')
                            ->success()
                            ->send();
                    }),

                Action::make('rejeter')
                    ->label('Rejeter')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (Signalement $record): bool => $record->statut === 'en_attente')
                    ->action(function (Signalement $record): void {
                        $record->update([
                            'statut' => 'rejete',
                            'traite_par_id' => auth()->id(),
                            'traite_le' => now(),
                        ]);

                        Notification::make()
                            ->title('Signalement rejeté')
                            ->info()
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
