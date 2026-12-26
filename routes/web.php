<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::domain((string) config('zy4.landing_domain'))->group(function (): void {
    Route::get('/', fn () => view('landing'))->name('landing');
});

Route::domain((string) config('zy4.panel_domain'))->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('panel.login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('panel.login.submit');
        Route::get('/register', [AuthController::class, 'showRegister'])->name('panel.register');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:3,1')->name('panel.register.submit');
    });

    Route::middleware('auth')->group(function (): void {
        Route::get('/', fn () => redirect()->route('panel.dashboard'))->name('panel.home');
        Route::get('/dashboard', fn () => view('panel'))->name('panel.dashboard');
        Route::post('/logout', [AuthController::class, 'logout'])->name('panel.logout');
    });
});

Route::fallback(fn () => response()->view('errors.domain', [], 404));
