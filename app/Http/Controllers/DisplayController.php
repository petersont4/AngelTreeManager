<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A full-screen page for a TV on pickup day.
 *
 * The page asks its own address for the numbers again every few seconds. Only family
 * numbers are sent, never names, because anyone walking by can read the screen.
 */
abstract class DisplayController extends Controller
{
    /** The name of the page's view. */
    protected string $view;

    /** The numbers on the screen, in the shape that the page's script expects. */
    abstract protected function families(): array;

    public function __invoke(Request $request): Response|JsonResponse
    {
        $data = [
            'time' => now()->format('g:i A'),
            'families' => $this->families(),
        ];

        $response = $request->expectsJson()
            ? response()->json($data)
            : response()->view($this->view, [...$data, 'colors' => ColorScheme::current()->shades()]);

        // The page and the numbers share an address, so the browser must not mix them up.
        return $response->header('Cache-Control', 'no-store')->header('Vary', 'Accept');
    }
}
