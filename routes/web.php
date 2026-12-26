<?php

use Illuminate\\Support\\Facades\\Route;

Route::domain((string) config('zy4.landing_domain'))->group(function (): void {
    Route::get('/', fn () => view('landing'))->name('landing');
});

Route::domain((string) config('zy4.panel_domain'))->group(function (): void {
    Route::get('/', fn () => view('panel'))->name('panel.home');
});

Route::fallback(fn () => response()->view('errors.domain', [], 404));
