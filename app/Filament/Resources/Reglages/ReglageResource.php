<?php

namespace App\Filament\Resources\Reglages;

use App\Filament\Resources\Reglages\Pages\CreateReglage;
use App\Filament\Resources\Reglages\Pages\EditReglage;
use App\Filament\Resources\Reglages\Pages\ListReglages;
use App\Filament\Resources\Reglages\Schemas\ReglageForm;
use App\Filament\Resources\Reglages\Tables\ReglagesTable;
use App\Models\Reglage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ReglageResource extends Resource
{
    protected static ?string $model = Reglage::class;

    protected static ?string $modelLabel = 'réglage';

    protected static ?string $pluralModelLabel = 'réglages';

    protected static ?string $navigationLabel = 'Réglages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return ReglageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReglagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReglages::route('/'),
            'create' => CreateReglage::route('/create'),
            'edit' => EditReglage::route('/{record}/edit'),
        ];
    }
}
