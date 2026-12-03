<?php

namespace App\Filament\Resources\Bibliotheques;

use App\Filament\Resources\Bibliotheques\Pages\ListBibliotheques;
use App\Filament\Resources\Bibliotheques\Schemas\BibliothequeForm;
use App\Filament\Resources\Bibliotheques\Tables\BibliothequesTable;
use App\Models\Bibliotheque;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BibliothequeResource extends Resource
{
    protected static ?string $model = Bibliotheque::class;

    protected static ?string $modelLabel = 'bibliothèque';

    protected static ?string $pluralModelLabel = 'bibliothèques';

    protected static ?string $navigationLabel = 'Bibliothèques';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    public static function form(Schema $schema): Schema
    {
        return BibliothequeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BibliothequesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBibliotheques::route('/'),
        ];
    }
}
