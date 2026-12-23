<?php

namespace App\Filament\Resources\Families\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Families\Actions\PrintBagTags;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\PaperForm;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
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
                ->visible(fn () => auth()->user()->can(Permission::ManageFamilies->value))
                ->schema([
                    TextInput::make('count')
                        ->label('How many forms do you need?')
                        ->validationAttribute('number of forms')
                        ->helperText('Two are printed on each sheet. Every form gets its own barcode, so print new ones here instead of photocopying.')
                        ->required()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(500)
                        ->default(50),
                ])
                ->modalSubmitActionLabel('Make the forms')
                ->action(fn (array $data) => $this->redirect(
                    route('filament.admin.families.blank-forms', ['batch' => PaperForm::createBatch((int) $data['count'])]),
                )),
            PrintBagTags::forNew(),
            CreateAction::make()
                ->label('Register a family'),
        ];
    }
}
