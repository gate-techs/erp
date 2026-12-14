<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\dashboard\Analytics;

// Language Switcher Route
Route::get('lang/{locale}', [LanguageController::class, 'swap'])->name('lang.swap');

// Fresh CSRF Token Endpoint (prevents 419 Page Expired on mobile WebView / bfcache)
Route::get('csrf-token', function () {
    return response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->name('csrf.token');

// Authentication Routes (Guest)
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

// Protected Application Routes (Authenticated)
Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Main Dashboard Route
    Route::get('/', [Analytics::class, 'index'])->name('dashboard-analytics');

    // Global Search API
    Route::get('/global-search', [\App\Http\Controllers\GlobalSearchController::class, 'search'])->name('global.search');
});