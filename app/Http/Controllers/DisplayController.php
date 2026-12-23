<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A full-screen page for a TV on pickup day.
 *
 * The page asks its own address for the households again every few seconds. Anyone walking
 * by can read the screen, so send no more than it has to show.
 */
abstract class DisplayController extends Controller
{
    /** The name of the page's view. */
    protected string $view;

    /** The households on the screen, in the shape that the page's script expects. */
    abstract protected function households(): array;

    /**
     * Everything the page asks for. A screen with more than households on it adds to this.
     *
     * @return array<string, mixed>
     */
    protected function data(): array
    {
        return [
            'time' => now()->format('g:i A'),
            'households' => $this->households(),
        ];
    }

    public function __invoke(Request $request): Response|JsonResponse
    {
        $data = $this->data();

        $response = $request->expectsJson()
            ? response()->json($data)
            : response()->view($this->view, ['data' => $data, 'colors' => ColorScheme::current()->shades()]);

        // The page and its data share an address, so the browser must not mix them up.
        return $response->header('Cache-Control', 'no-store')->header('Vary', 'Accept');
    }
}
