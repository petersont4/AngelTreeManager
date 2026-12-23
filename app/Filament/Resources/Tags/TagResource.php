<?php

namespace App\Filament\Resources\Tags;

use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Tags\Tables\TagsTable;
use App\Models\Wish;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Each wish is one tag. */
class TagResource extends Resource
{
    protected static ?string $model = Wish::class;

    protected static ?string $modelLabel = 'tag';

    protected static ?string $slug = 'tags';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return TagsTable::configure($table);
    }

    /** Filament hides the search bar from people who cannot search anything. What it finds is in App\Filament\TopSearch. */
    public static function canGloballySearch(): bool
    {
        return static::canAccess();
    }

    /**
     * Tags have no page of their own, so the top search bar and the scan button open the household's registration.
     * People who may see tags but not households get the Tags list instead.
     *
     * @param  Wish  $record
     */
    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return HouseholdResource::canView($record->child->household)
            ? HouseholdResource::getUrl('view', ['record' => $record->child->household])
            : self::getUrl(parameters: ['search' => $record->child->full_number]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTags::route('/'),
        ];
    }
}
