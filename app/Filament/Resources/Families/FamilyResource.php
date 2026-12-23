<?php

namespace App\Filament\Resources\Families;

use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Families\Pages\EditFamily;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ShowPickupDetails;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\Families\Schemas\FamilyForm;
use App\Filament\Resources\Families\Tables\FamiliesTable;
use App\Models\Family;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class FamilyResource extends Resource
{
    protected static ?string $model = Family::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 0;

    // The full number is worked out from two columns, so it cannot be a $recordTitleAttribute.
    public static function hasRecordTitle(): bool
    {
        return true;
    }

    /** @param  Family|null  $record */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record ? "Family {$record->full_number}" : static::getModelLabel();
    }

    public static function form(Schema $schema): Schema
    {
        return FamilyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FamiliesTable::configure($table);
    }

    /** Filament hides the search bar from people who cannot search anything. What it finds is in App\Filament\TopSearch. */
    public static function canGloballySearch(): bool
    {
        return static::canAccess();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFamilies::route('/'),
            'create' => CreateFamily::route('/create'),
            'view' => ViewFamily::route('/{record}'),
            'edit' => EditFamily::route('/{record}/edit'),
            'pickup' => ShowPickupDetails::route('/{record}/pickup'),
        ];
    }
}
