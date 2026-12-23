<?php

namespace App\Filament\Resources\ProgramYears;

use App\Filament\Resources\ProgramYears\Pages\CreateProgramYear;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Filament\Resources\ProgramYears\Pages\ListProgramYears;
use App\Filament\Resources\ProgramYears\Schemas\ProgramYearForm;
use App\Filament\Resources\ProgramYears\Tables\ProgramYearsTable;
use App\Models\ProgramYear;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ProgramYearResource extends Resource
{
    protected static ?string $model = ProgramYear::class;

    protected static ?string $navigationLabel = 'Program years';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'Site setup';

    protected static ?string $recordTitleAttribute = 'year';

    public static function form(Schema $schema): Schema
    {
        return ProgramYearForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProgramYearsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProgramYears::route('/'),
            'create' => CreateProgramYear::route('/create'),
            'edit' => EditProgramYear::route('/{record}/edit'),
        ];
    }
}
