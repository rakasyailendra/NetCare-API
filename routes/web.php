<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return response()->json([
        'app' => 'Wayconet API (CV Warajaya Solve Techindo)',
        'status' => 'running',
    ]);
});

// Fallback route to serve public storage files even when symlink is unavailable on Windows
Route::get('/storage/{path}', function (string $path) {
    if (! Storage::disk('public')->exists($path)) {
        abort(404);
    }

    return Storage::disk('public')->response($path);
})->where('path', '.*');
