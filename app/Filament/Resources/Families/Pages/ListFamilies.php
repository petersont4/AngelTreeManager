<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Resources\Families\Actions\PrintBagTags;
use App\Filament\Resources\Families\FamilyResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListFamilies extends ListRecords
{
    protected static string $resource = FamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('blankForms')
                ->label('Blank paper forms')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(route('filament.admin.families.blank-form'))
                ->openUrlInNewTab(),
            PrintBagTags::forNew(),
            CreateAction::make()
                ->label('Register a family'),
        ];
    }
}
