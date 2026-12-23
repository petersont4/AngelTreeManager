<?php

namespace App\Exceptions;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

use function Livewire\after;

/**
 * What someone sees instead of a page they may not open: the site as usual, menu included,
 * so they can go somewhere else.
 */
class ForbiddenPage
{
    /**
     * Returning null leaves Laravel's own error page, for everything else and for:
     * - a deactivated account, which should not see the menu
     * - Livewire's background requests, whose errors open in a small window on top of the page
     */
    public static function render(HttpExceptionInterface $exception, Request $request): ?Response
    {
        $panel = Filament::getCurrentPanel();
        $user = $panel?->auth()->user();

        if ($exception->getStatusCode() !== 403
            || $request->expectsJson()
            || $request->hasHeader('X-Livewire')
            || ! $user instanceof User
            || ! $user->canAccessPanel($panel)) {
            return null;
        }

        // The menu and the search bar are Livewire components. Livewire repeats the permission check of the
        // page they are on each time they are used, and here that check always fails. So they are marked
        // as being on the dashboard, which everyone who is logged in can open.
        $stop = after('dehydrate', function ($component, ComponentContext $context): void {
            $context->addMemo('path', '/');
            $context->addMemo('method', 'GET');
            $context->addMemo('route', ['uri' => '/', 'domain' => null]);
        });

        try {
            return response()->view('forbidden', status: 403, headers: $exception->getHeaders());
        } finally {
            $stop();
        }
    }
}
