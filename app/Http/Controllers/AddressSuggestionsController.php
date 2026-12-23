<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Support\AddressSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The list under an address box. Its own page, so that a slow answer never holds up saving the form. */
class AddressSuggestionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny([Permission::ManageFamilies->value, Permission::ManageLocations->value]), 403);

        $request->validate(['typed' => ['required', 'string', 'max:255']]);

        return response()->json(AddressSearch::find($request->input('typed')));
    }
}
