<?php

namespace App\Http\Controllers;

use App\Enums\ColorScheme;
use App\Models\Family;
use App\Models\ProgramYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The screen in the warehouse that shows which bags to get on pickup day.
 *
 * The page asks this same address for the list again every few seconds. Only bag
 * numbers are sent, never names, because anyone walking by can read the screen.
 */
class WarehouseDisplayController extends Controller
{
    /** How long a bag that was just called up stands out. */
    private const NEW_FOR_SECONDS = 30;

    public function __invoke(Request $request): Response|JsonResponse
    {
        $data = [
            'time' => now()->format('g:i A'),
            'bags' => $this->bags(),
        ];

        $response = $request->expectsJson()
            ? response()->json($data)
            : response()->view('warehouse-display', [...$data, 'colors' => ColorScheme::current()->shades()]);

        // The page and the list share an address, so the browser must not mix them up.
        return $response->header('Cache-Control', 'no-store')->header('Vary', 'Accept');
    }

    /**
     * The bags to get, first called first.
     *
     * Only today's calls, so a bag nobody marked as picked up yesterday is not in the way.
     *
     * @return list<array{number: string, isNew: bool}>
     */
    private function bags(): array
    {
        $year = ProgramYear::current();

        if ($year === null) {
            return [];
        }

        return $year->families()
            ->calledUp()
            ->where('called_up_at', '>=', today())
            ->get()
            ->map(fn (Family $family) => [
                'number' => $family->setRelation('programYear', $year)->full_number,
                'isNew' => $family->called_up_at->gt(now()->subSeconds(self::NEW_FOR_SECONDS)),
            ])
            ->values()
            ->all();
    }
}
