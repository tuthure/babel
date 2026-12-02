<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bibliotheques\Tables;

use App\Models\Bibliotheque;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Http;

class BibliothequesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('identifiant')
                    ->label('Identifiant')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nom')
                    ->label('Nom')
                    ->searchable(),
                IconColumn::make('est_locale')
                    ->label('Locale')
                    ->boolean(),
                TextColumn::make('etat')
                    ->label('État')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'en_ligne' => 'En ligne',
                        'hors_ligne' => 'Hors ligne',
                        default => 'Inconnu',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'en_ligne' => 'success',
                        'hors_ligne' => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('url_actuelle')
                    ->label('URL API')
                    ->searchable(),
                TextColumn::make('echecs_consecutifs')
                    ->label('Échecs')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('dernier_contact_le')
                    ->label('Dernier contact le')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('testerConnexion')
                    ->label('Tester')
                    ->icon('heroicon-o-signal')
                    ->color('info')
                    ->action(function (Bibliotheque $record): void {
                        if ($record->est_locale) {
                            Notification::make()->title('Bibliothèque locale (toujours en ligne)')->info()->send();

                            return;
                        }

                        try {
                            $res = Http::timeout(2.0)->get(rtrim($record->url_actuelle, '/').'/api/v1/identite');
                            if ($res->successful()) {
                                $record->update([
                                    'etat' => 'en_ligne',
                                    'dernier_contact_le' => now(),
                                    'echecs_consecutifs' => 0,
                                ]);
                                Notification::make()->title("Connexion réussie avec {$record->identifiant}")->success()->send();
                            } else {
                                $nouveauxEchecs = $record->echecs_consecutifs + 1;
                                $record->update([
                                    'echecs_consecutifs' => $nouveauxEchecs,
                                    'etat' => $nouveauxEchecs >= 3 ? 'hors_ligne' : $record->etat,
                                ]);
                                Notification::make()->title("Réponse inattendue ({$res->status()})")->warning()->send();
                            }
                        } catch (\Throwable) {
                            $nouveauxEchecs = $record->echecs_consecutifs + 1;
                            $record->update([
                                'echecs_consecutifs' => $nouveauxEchecs,
                                'etat' => $nouveauxEchecs >= 3 ? 'hors_ligne' : $record->etat,
                            ]);
                            Notification::make()->title("Pair injoignable (échec #{$nouveauxEchecs})")->danger()->send();
                        }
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
