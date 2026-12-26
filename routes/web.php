<?php

use Illuminate\\Support\\Facades\\Route;

Route::domain(env('LANDING_DOMAIN', 'localhost'))->group(function (): void {
    Route::get('/', fn () => view('landing'))->name('landing');
});

Route::domain(env('PANEL_DOMAIN', 'panel.localhost'))->group(function (): void {
    Route::get('/', fn () => view('panel'))->name('panel.home');
});

Route::fallback(fn () => response()->view('errors.domain', [], 404));
