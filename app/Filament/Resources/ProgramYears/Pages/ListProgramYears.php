<?php

namespace App\Filament\Resources\ProgramYears\Pages;

use App\Filament\Resources\ProgramYears\ProgramYearResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProgramYears extends ListRecords
{
    protected static string $resource = ProgramYearResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Set up a new year'),
        ];
    }
}
