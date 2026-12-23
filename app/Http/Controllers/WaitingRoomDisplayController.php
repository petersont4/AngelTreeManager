<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\WaitingRoomVideo;

/**
 * The screen in the waiting room: a video, and the households that have been called on pickup day.
 *
 * It shows names, which are also called out loud.
 */
class WaitingRoomDisplayController extends DisplayController
{
    /** Longer than in the warehouse, because households aren't watching the screen all the time. */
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
     * Every household that is called up and doesn't have its bag yet, the newest call first.
     *
     * @return list<array{number: string, name: string, isNew: bool}>
     */
    protected function households(): array
    {
        return Household::query()->calledUp()->with('programYear')->get()
            ->reverse()
            ->map(fn (Household $household) => [
                'number' => $household->full_number,
                'name' => $household->guardian_name,
                'isNew' => $household->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
            ])
            ->values()
            ->all();
    }
}
