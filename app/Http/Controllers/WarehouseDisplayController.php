<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use App\Models\Family;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The screen in the warehouse that shows whose bags are needed on pickup day.
 *
 * The page asks this same address for the numbers again every few seconds. Only family
 * numbers are sent, never names, because anyone walking by can read the screen.
 */
class WarehouseDisplayController extends Controller
{
    /** How long a family that was just called up stands out. */
    private const NEW_FOR_SECONDS = 30;

    public function __invoke(Request $request): Response|JsonResponse
    {
        $data = [
            'time' => now()->format('g:i A'),
            'families' => $this->families(),
        ];

        $response = $request->expectsJson()
            ? response()->json($data)
            : response()->view('warehouse-display', [...$data, 'colors' => ColorScheme::current()->shades()]);

        // The page and the numbers share an address, so the browser must not mix them up.
        return $response->header('Cache-Control', 'no-store')->header('Vary', 'Accept');
    }

    /**
     * The families on each part of the screen, the one to serve first at the top.
     *
     * @return array{ready: string|null, upNext: list<array{number: string, isNew: bool}>, checkedIn: list<string>}
     */
    private function families(): array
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
