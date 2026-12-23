<?php

namespace App\Http\Controllers;

use App\Models\PaperForm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Makes blank appointment cards, and shows the page that prints them. */
class BlankFormsController extends Controller
{
    /** The most cards to make at once. */
    public const MOST = 500;

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['count' => ['required', 'integer', 'min:1', 'max:'.self::MOST]]);

        // A page of its own, so reloading it does not make more cards.
        return to_route('filament.admin.households.blank-forms', ['batch' => PaperForm::createBatch($request->integer('count'))]);
    }

    public function show(string $batch): View
    {
        $forms = PaperForm::query()->where('batch', $batch)->orderBy('id')->get();

        abort_if($forms->isEmpty(), 404);

        return view('households.blank-forms', ['forms' => $forms]);
    }
}
