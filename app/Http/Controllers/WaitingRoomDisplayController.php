<?php

namespace App\Http\Controllers;

use App\Models\Family;

/** The screen in the waiting room that shows which families have been called on pickup day. */
class WaitingRoomDisplayController extends DisplayController
{
    /** Longer than in the warehouse, because families aren't watching the screen all the time. */
    private const NEW_FOR_SECONDS = 60;

    protected string $view = 'waiting-room-display';

    /**
     * Every family that is called up and doesn't have its bag yet, the newest call first.
     *
     * @return list<array{number: string, isNew: bool}>
     */
    protected function families(): array
    {
        return Family::query()->calledUp()->with('programYear')->get()
            ->reverse()
            ->map(fn (Family $family) => [
                'number' => $family->full_number,
                'isNew' => $family->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
            ])
            ->values()
            ->all();
    }
}
