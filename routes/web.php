<?php

use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\HostingOrderController as AdminHostingOrderController;
use App\Http\Controllers\Admin\PterodactylController as AdminPterodactylController;
use App\Http\Controllers\Admin\TopUpController as AdminTopUpController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\GeneralSettingsController as AdminGeneralSettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HostingOrderController;
use App\Http\Controllers\ClientApiKeyController;
use App\Http\Controllers\ServerControlController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\ServerResourceController;
use App\Http\Controllers\TopUpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Models\Product;
use App\Models\HostingOrder;
use App\Models\TopUpRequest;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::domain((string) config('zy4.landing_domain'))->group(function (): void {
    Route::get('/', fn () => view('landing', ['featuredProducts' => Product::available()->orderBy('sort_order')->orderBy('price')->limit(3)->get()]))->name('landing');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
});

Route::domain((string) config('zy4.account_domain'))->group(function (): void {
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
            Route::get('/settings/profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::put('/settings/profile', [ProfileController::class, 'update'])->middleware('throttle:5,10')->name('profile.update');
            Route::put('/settings/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:5,10')->name('profile.password');
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
            Route::get('/checkout/{product:slug}', [CheckoutController::class, 'show'])->name('checkout.show');
            Route::post('/checkout/{product:slug}', [CheckoutController::class, 'store'])->middleware('throttle:5,10')->name('checkout.store');
            Route::get('/orders', [HostingOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [HostingOrderController::class, 'show'])->name('orders.show');
            Route::post('/orders/{order}/cancel', [HostingOrderController::class, 'cancelQueued'])->middleware('throttle:5,1')->name('orders.cancel');
            Route::post('/orders/{order}/renew', [HostingOrderController::class, 'renew'])->middleware('throttle:3,10')->name('orders.renew');
            Route::get('/servers', [HostingOrderController::class, 'servers'])->name('servers.index');
            Route::get('/settings/pterodactyl-client', [ClientApiKeyController::class, 'show'])->name('client-api-key.show');
            Route::put('/settings/pterodactyl-client', [ClientApiKeyController::class, 'update'])->middleware('throttle:5,10')->name('client-api-key.update');
            Route::delete('/settings/pterodactyl-client', [ClientApiKeyController::class, 'destroy'])->middleware('throttle:5,10')->name('client-api-key.destroy');
            Route::get('/servers/{order}/console', [ServerControlController::class, 'console'])->name('servers.console');
            Route::get('/servers/{order}/console/credentials', [ServerControlController::class, 'websocket'])->middleware('throttle:30,1')->name('servers.console.credentials');
            Route::get('/servers/{order}/resources', [ServerControlController::class, 'resources'])->middleware('throttle:30,1')->name('servers.resources');
            Route::get('/servers/{order}/details', [ServerControlController::class, 'details'])->middleware('throttle:30,1')->name('servers.details');
            Route::post('/servers/{order}/power', [ServerControlController::class, 'power'])->middleware('throttle:10,1')->name('servers.power');
            Route::post('/servers/{order}/command', [ServerControlController::class, 'command'])->middleware('throttle:30,1')->name('servers.command');
            Route::get('/servers/{order}/backups', [ServerResourceController::class, 'backups'])->name('servers.backups');
            Route::post('/servers/{order}/backups', [ServerResourceController::class, 'createBackup'])->middleware('throttle:5,10')->name('servers.backups.create');
            Route::post('/servers/{order}/backups/{backup}/restore', [ServerResourceController::class, 'restoreBackup'])->middleware('throttle:5,1')->name('servers.backups.restore');
            Route::delete('/servers/{order}/backups/{backup}', [ServerResourceController::class, 'deleteBackup'])->middleware('throttle:10,1')->name('servers.backups.delete');
            Route::get('/servers/{order}/databases', [ServerResourceController::class, 'databases'])->name('servers.databases');
            Route::post('/servers/{order}/databases', [ServerResourceController::class, 'createDatabase'])->middleware('throttle:5,1')->name('servers.databases.create');
            Route::post('/servers/{order}/databases/{database}/rotate', [ServerResourceController::class, 'rotateDatabase'])->middleware('throttle:5,1')->name('servers.databases.rotate');
            Route::delete('/servers/{order}/databases/{database}', [ServerResourceController::class, 'deleteDatabase'])->middleware('throttle:10,1')->name('servers.databases.delete');
            Route::get('/servers/{order}/files', [FileManagerController::class, 'index'])->name('servers.files');
            Route::get('/servers/{order}/files/edit', [FileManagerController::class, 'edit'])->name('servers.files.edit');
            Route::put('/servers/{order}/files/edit', [FileManagerController::class, 'update'])->middleware('throttle:20,1')->name('servers.files.update');
            Route::post('/servers/{order}/files/upload', [FileManagerController::class, 'upload'])->middleware('throttle:10,1')->name('servers.files.upload');
            Route::post('/servers/{order}/files/folder', [FileManagerController::class, 'createFolder'])->middleware('throttle:10,1')->name('servers.files.folder');
            Route::post('/servers/{order}/files/delete', [FileManagerController::class, 'delete'])->middleware('throttle:10,1')->name('servers.files.delete');
            Route::post('/servers/{order}/files/rename', [FileManagerController::class, 'rename'])->middleware('throttle:10,1')->name('servers.files.rename');
            Route::get('/servers/{order}/files/download', [FileManagerController::class, 'download'])->name('servers.files.download');

            Route::get('/wallet/topups', [TopUpController::class, 'index'])->name('topups.index');
            Route::get('/wallet/topups/create', [TopUpController::class, 'create'])->name('topups.create');
            Route::post('/wallet/topups', [TopUpController::class, 'store'])->middleware('throttle:5,10')->name('topups.store');
            Route::get('/wallet/topups/{topup}', [TopUpController::class, 'show'])->name('topups.show');
            Route::get('/wallet/topups/{topup}/proof', [TopUpController::class, 'proof'])->name('topups.proof');
            Route::get('/wallet/qris', [TopUpController::class, 'qris'])->name('topups.qris');

            Route::prefix('/admin')->name('admin.')->middleware('admin')->group(function (): void {
                Route::get('/', fn () => view('admin.dashboard', [
                    'customerCount' => User::count(),
                    'productCount' => Product::count(),
                    'queuedOrders' => HostingOrder::where('status', 'queued')->count(),
                    'activeOrders' => HostingOrder::where('status', 'active')->count(),
                    'pendingTopups' => TopUpRequest::where('status', 'pending')->count(),
                    'recentOrders' => HostingOrder::with(['user', 'product'])->latest()->limit(6)->get(),
                    'recentTopups' => TopUpRequest::with('user')->where('status', 'pending')->latest()->limit(5)->get(),
                ]))->name('dashboard');
                Route::get('/pterodactyl', [AdminPterodactylController::class, 'settings'])->name('pterodactyl.settings');
                Route::put('/pterodactyl', [AdminPterodactylController::class, 'update'])->name('pterodactyl.update');
                Route::post('/pterodactyl/test', [AdminPterodactylController::class, 'test'])->middleware('throttle:5,1')->name('pterodactyl.test');
                Route::post('/pterodactyl/node-priorities', [AdminPterodactylController::class, 'updateNodePriorities'])->name('pterodactyl.node-priorities');
                Route::post('/pterodactyl/sync-nodes', [AdminPterodactylController::class, 'syncNodes'])->middleware('throttle:5,1')->name('pterodactyl.sync-nodes');
                Route::post('/pterodactyl/sync-allocations', [AdminPterodactylController::class, 'syncAllocations'])->middleware('throttle:5,1')->name('pterodactyl.sync-allocations');
                Route::post('/pterodactyl/sync-eggs', [AdminPterodactylController::class, 'syncEggs'])->middleware('throttle:5,1')->name('pterodactyl.sync-eggs');

                Route::get('/settings/general', [AdminGeneralSettingsController::class, 'edit'])->name('settings.general.edit');
                Route::put('/settings/general', [AdminGeneralSettingsController::class, 'update'])->name('settings.general.update');
                Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
                Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
                Route::post('/users/{user}/wallet', [AdminUserController::class, 'adjustWallet'])->middleware('throttle:10,1')->name('users.wallet');
                Route::get('/orders', [AdminHostingOrderController::class, 'index'])->name('orders.index');
                Route::get('/orders/{order}', [AdminHostingOrderController::class, 'show'])->name('orders.show');
                Route::post('/orders/{order}/allocation', [AdminHostingOrderController::class, 'assignAllocation'])->name('orders.allocation');
                Route::post('/orders/{order}/suspend', [AdminHostingOrderController::class, 'suspend'])->name('orders.suspend');
                Route::post('/orders/{order}/unsuspend', [AdminHostingOrderController::class, 'unsuspend'])->name('orders.unsuspend');

                Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
                Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
                Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
                Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
                Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
                Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])->name('products.destroy');

                Route::get('/topups', [AdminTopUpController::class, 'index'])->name('topups.index');
                Route::get('/topups/settings', [AdminTopUpController::class, 'settings'])->name('topups.settings');
                Route::put('/topups/settings', [AdminTopUpController::class, 'updateSettings'])->name('topups.settings.update');
                Route::get('/topups/{topup}', [AdminTopUpController::class, 'show'])->name('topups.show');
                Route::get('/topups/{topup}/proof', [AdminTopUpController::class, 'proof'])->name('topups.proof');
                Route::post('/topups/{topup}/approve', [AdminTopUpController::class, 'approve'])->name('topups.approve');
                Route::post('/topups/{topup}/reject', [AdminTopUpController::class, 'reject'])->name('topups.reject');
            });
        });
    });
});

Route::fallback(fn () => response()->view('errors.domain', [], 404));
