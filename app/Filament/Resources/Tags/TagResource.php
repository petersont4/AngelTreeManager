<?php

namespace App\Filament\Resources\Tags;

use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Tags\Tables\TagsTable;
use App\Models\Wish;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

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

    public static function getPages(): array
    {
        return [
            'index' => ListTags::route('/'),
        ];
    }
}
