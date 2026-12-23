<?php

namespace App\Filament;

use Filament\Facades\Filament;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Filament's popup, except that one reporting a problem is also kept in the list behind the bell.
 *
 * AppServiceProvider makes Notification::make() return this class, so every popup follows
 * the rule without having to ask for it.
 */
class PopupNotification extends Notification
{
    public function send(): static
    {
        if (in_array($this->getStatus(), ['warning', 'danger'], strict: true)) {
            // Saved as read, because the person sees the popup. The number on the bell is for alerts they have not seen.
            Filament::auth()->user()?->notifications()->create([
                'id' => Str::orderedUuid()->toString(),
                'type' => DatabaseNotification::class,
                'data' => $this->getDatabaseMessage(),
                'read_at' => now(),
            ]);
        }

        return parent::send();
    }
}
