<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\StreetAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The list under an address box. Its own page, so that looking it up never holds up saving the form. */
class AddressSuggestionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny([Permission::ManageHouseholds->value, Permission::ManageLocations->value]), 403);

        $request->validate(['typed' => ['required', 'string', 'max:255']]);

        return response()->json(StreetAddress::suggestionsFor($request->input('typed')));
    }
}
