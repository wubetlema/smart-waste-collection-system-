<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // The backend is an API-only application; the public site is the static frontend.
    return response()->json(['status' => 'ok', 'service' => 'SmartWaste Kombolcha API']);
});
