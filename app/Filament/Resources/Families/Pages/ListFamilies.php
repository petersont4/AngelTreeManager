<?php

namespace App\Filament\Resources\Families\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Families\Actions\PrintBagTags;
use App\Filament\Resources\Families\FamilyResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ListFamilies extends ListRecords
{
    protected static string $resource = FamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('blankForms')
                ->label('Blank appointment cards')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => auth()->user()->can(Permission::ManageFamilies->value))
                ->modalWidth(Width::Medium)
                ->modalContent(view('families.ask-blank-forms'))
                // That view has a form and buttons of its own.
                ->formWrapper(false)
                ->modalSubmitAction(false)
                ->modalCancelAction(false),
            PrintBagTags::forNew(),
            CreateAction::make()
                ->label('Register a family'),
        ];
    }
}
