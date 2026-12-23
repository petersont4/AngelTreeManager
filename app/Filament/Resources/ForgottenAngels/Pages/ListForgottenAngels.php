<?php

namespace App\Filament\Resources\ForgottenAngels\Pages;

use App\Filament\Resources\ForgottenAngels\Actions\PrintForgottenAngels;
use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use Filament\Resources\Pages\ListRecords;

class ListForgottenAngels extends ListRecords
{
    protected static string $resource = ForgottenAngelResource::class;

    protected static ?string $title = 'Forgotten Angel tags';

    protected ?string $subheading = 'For spare gifts that are not meant for one particular child.';

    protected function getHeaderActions(): array
    {
        return [
            PrintForgottenAngels::make(),
        ];
    }
}
