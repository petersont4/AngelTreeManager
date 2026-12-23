<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The staff screens are registered by App\Providers\Filament\AdminPanelProvider.
// Pages outside them, such as the pickup day displays, will go here.

// The pickup details used to be a page of their own.
Route::redirect('/families/{household}/pickup', '/households/{household}');

// Households used to be called families. Bookmarks and saved notifications still have the old
// addresses, some with filters after the question mark, which Route::redirect would drop.
Route::get('/families/{path?}', function (Request $request, string $path = '') {
    return redirect()->to(rtrim("/households/{$path}", '/').($request->getQueryString() ? "?{$request->getQueryString()}" : ''));
})->where('path', '.*');
