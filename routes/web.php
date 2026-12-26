<?php

use App\\Http\\Controllers\\Admin\\ProductController as AdminProductController;
use App\\Http\\Controllers\\AuthController;
use App\\Http\\Controllers\\EmailVerificationController;
use App\\Http\\Controllers\\PasswordController;
use App\\Http\\Controllers\\ProductController;
use Illuminate\\Support\\Facades\\Route;

Route::domain((string) config('zy4.landing_domain'))->group(function (): void {
    Route::get('/', fn () => view('landing'))->name('landing');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
});

Route::domain((string) config('zy4.panel_domain'))->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('panel.login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('panel.login.submit');
        Route::get('/register', [AuthController::class, 'showRegister'])->name('panel.register');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:3,1')->name('panel.register.submit');
        Route::get('/forgot-password', [PasswordController::class, 'requestForm'])->name('password.request');
        Route::post('/forgot-password', [PasswordController::class, 'sendResetLink'])->middleware('throttle:3,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordController::class, 'resetForm'])->name('password.reset');
        Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
    });

    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['auth', 'signed', 'throttle:6,1'])->name('verification.verify');

    Route::middleware('auth')->group(function (): void {
        Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:6,1')->name('verification.send');
        Route::post('/logout', [AuthController::class, 'logout'])->name('panel.logout');

        Route::middleware('verified')->group(function (): void {
            Route::get('/', fn () => redirect()->route('panel.dashboard'))->name('panel.home');
            Route::get('/dashboard', fn () => view('panel'))->name('panel.dashboard');

            Route::prefix('/admin')->name('admin.')->middleware('admin')->group(function (): void {
                Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
                Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
                Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
                Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
                Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
                Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])->name('products.destroy');
            });
        });
    });
});

Route::fallback(fn () => response()->view('errors.domain', [], 404));
