<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\WaitingRoomVideo;

/**
 * The screen in the waiting room: a video, and the families that have been called on pickup day.
 *
 * It shows names, which are also called out loud.
 */
class WaitingRoomDisplayController extends DisplayController
{
    /** Longer than in the warehouse, because families aren't watching the screen all the time. */
    private const NEW_FOR_SECONDS = 60;

    protected string $view = 'waiting-room-display';

    protected function data(): array
    {
        return [
            ...parent::data(),
            'videos' => WaitingRoomVideo::query()->inOrder()->get()->map(fn (WaitingRoomVideo $video) => $video->url)->all(),
        ];
    }

    /**
     * Every family that is called up and doesn't have its bag yet, the newest call first.
     *
     * @return list<array{number: string, name: string, isNew: bool}>
     */
    protected function families(): array
    {
        return Family::query()->calledUp()->with('programYear')->get()
            ->reverse()
            ->map(fn (Family $family) => [
                'number' => $family->full_number,
                'name' => $family->guardian_name,
                'isNew' => $family->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
            ])
            ->values()
            ->all();
    }
}
