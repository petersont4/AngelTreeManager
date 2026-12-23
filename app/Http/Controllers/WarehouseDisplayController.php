<?php

namespace App\Http\Controllers;

use App\Models\Household;

/** The screen in the warehouse that shows whose bags are needed on pickup day. It shows no names. */
class WarehouseDisplayController extends DisplayController
{
    /** How long a household that was just called up stands out. */
    private const NEW_FOR_SECONDS = 30;

    protected string $view = 'warehouse-display';

    /**
     * The households on each part of the screen, the one to serve first at the top.
     *
     * @return array{ready: string|null, upNext: list<array{number: string, isNew: bool}>, checkedIn: list<string>}
     */
    protected function households(): array
    {
        // Households whose ID is checked are getting their gift card, so they go before the rest.
        [$idChecked, $called] = Household::query()->calledUp()->with('programYear')->get()
            ->partition(fn (Household $household) => $household->isPickupIdChecked());

        // One household gets its gift card at a time. Any others with a checked ID are right behind it.
        $ready = $idChecked->shift();

        return [
            'ready' => $ready?->full_number,
            'upNext' => $idChecked->concat($called)
                ->map(fn (Household $household) => [
                    'number' => $household->full_number,
                    'isNew' => $household->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
                ])
                ->values()
                ->all(),
            'checkedIn' => Household::query()->waiting()->with('programYear')->get()
                ->map(fn (Household $household) => $household->full_number)
                ->all(),
        ];
    }
}
