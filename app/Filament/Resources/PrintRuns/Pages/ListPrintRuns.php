<?php

namespace App\Filament\Resources\PrintRuns\Pages;

use App\Filament\Resources\PrintRuns\PrintRunResource;
use Filament\Resources\Pages\ListRecords;

class ListPrintRuns extends ListRecords
{
    protected static string $resource = PrintRunResource::class;

    protected static ?string $title = 'Print log';
}
