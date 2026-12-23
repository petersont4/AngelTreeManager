<?php

namespace App\Filament\Resources\Households\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Households\Actions\PrintBagTags;
use App\Filament\Resources\Households\HouseholdResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ListHouseholds extends ListRecords
{
    protected static string $resource = HouseholdResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('blankForms')
                ->label('Blank appointment cards')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => auth()->user()->can(Permission::ManageHouseholds->value))
                ->modalWidth(Width::Medium)
                ->modalContent(view('households.ask-blank-forms'))
                // That view has a form and buttons of its own.
                ->formWrapper(false)
                ->modalSubmitAction(false)
                ->modalCancelAction(false),
            PrintBagTags::forNew(),
            CreateAction::make()
                ->label('Register a household'),
        ];
    }
}
