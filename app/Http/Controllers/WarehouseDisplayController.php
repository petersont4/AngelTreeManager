<?php

namespace App\Http\Controllers;

use App\Models\Family;

/** The screen in the warehouse that shows whose bags are needed on pickup day. It shows no names. */
class WarehouseDisplayController extends DisplayController
{
    /** How long a family that was just called up stands out. */
    private const NEW_FOR_SECONDS = 30;

    protected string $view = 'warehouse-display';

    /**
     * The families on each part of the screen, the one to serve first at the top.
     *
     * @return array{ready: string|null, upNext: list<array{number: string, isNew: bool}>, checkedIn: list<string>}
     */
    protected function families(): array
    {
        // Families whose ID is checked are getting their gift card, so they go before the rest.
        [$idChecked, $called] = Family::query()->calledUp()->with('programYear')->get()
            ->partition(fn (Family $family) => $family->isPickupIdChecked());

        // One family gets its gift card at a time. Any others with a checked ID are right behind it.
        $ready = $idChecked->shift();

        return [
            'ready' => $ready?->full_number,
            'upNext' => $idChecked->concat($called)
                ->map(fn (Family $family) => [
                    'number' => $family->full_number,
                    'isNew' => $family->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
                ])
                ->values()
                ->all(),
            'checkedIn' => Family::query()->waiting()->with('programYear')->get()
                ->map(fn (Family $family) => $family->full_number)
                ->all(),
        ];
    }
}
