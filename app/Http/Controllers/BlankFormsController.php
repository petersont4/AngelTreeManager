<?php

namespace App\Http\Controllers;

use App\Models\PaperForm;
use Illuminate\Contracts\View\View;

/** The page that prints a batch of blank paper forms. */
class BlankFormsController extends Controller
{
    public function __invoke(string $batch): View
    {
        $forms = PaperForm::query()->where('batch', $batch)->orderBy('id')->get();

        abort_if($forms->isEmpty(), 404);

        return view('families.blank-forms', ['forms' => $forms]);
    }
}
