<?php

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;

/** For a list whose own order means something: a button above it that ends the sorting. Hidden while it isn't sorted. */
class BackToOrderAction
{
    public static function make(string $label): Action
    {
        return Action::make('backToOrder')
            ->label($label)
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (HasTable $livewire) => $livewire->getTableSortColumn() !== null)
            ->action(function (HasTable $livewire) {
                $livewire->tableSort = null;
                $livewire->updatedTableSort();
            });
    }
}
