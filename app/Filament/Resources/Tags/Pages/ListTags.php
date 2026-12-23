<?php

namespace App\Filament\Resources\Tags\Pages;

use App\Filament\Resources\Tags\Actions\PaperMeasurementsAction;
use App\Filament\Resources\Tags\Actions\PrintPendingTagsAction;
use App\Filament\Resources\Tags\TagResource;
use App\Models\PrintRun;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListTags extends ListRecords
{
    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testSheet')
                ->label('Test sheet')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('create', PrintRun::class))
                ->url(route('filament.admin.tags.test-sheet'))
                ->openUrlInNewTab(),
            PaperMeasurementsAction::make(),
            PrintPendingTagsAction::make(),
        ];
    }
}
