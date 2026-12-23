<?php

use Illuminate\Support\Facades\Route;

// The staff screens are registered by App\Providers\Filament\AdminPanelProvider.
// Pages outside them, such as the pickup day displays, will go here.

// The pickup details used to be a page of their own.
Route::redirect('/families/{family}/pickup', '/families/{family}');
