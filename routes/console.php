<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\HostingOrder;
use App\Services\PterodactylApi;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use App\Models\Product;
use App\Models\Setting;
use App\Services\PterodactylCapacitySyncService;

Artisan::command('zy4:about', function (): void {
    $this->info('ZY4 NextPtero application bootstrap is installed.');
})->purpose('Display basic ZY4 NextPtero application information.');


Artisan::command('zy4:expire-servers', function (PterodactylApi $api): void {
    $orders = HostingOrder::query()
        ->where('status', 'active')
        ->whereNotNull('expires_at')
        ->where('expires_at', '<=', now())
        ->get();

    $expired = 0;
    foreach ($orders as $order) {
        try {
            if (! $order->pterodactyl_server_id) {
                continue;
            }

            $api->suspendServer((int) $order->pterodactyl_server_id);
            $order->forceFill(['status' => 'suspended'])->save();
            $order->user?->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Server kedaluwarsa',
                'message' => 'Server '.$order->server_name.' telah melewati masa aktif dan disuspend otomatis. Perpanjang untuk mengaktifkannya kembali.',
                'url' => route('orders.show', $order),
                'order_id' => $order->id,
                'status' => 'warning',
            ]));
            AdminAuditLog::record('hosting_order.expired', $order, [
                'server_id' => $order->pterodactyl_server_id,
                'expired_at' => $order->expires_at?->toIso8601String(),
            ]);
            $expired++;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Gagal suspend order '.$order->uuid.': '.$exception->getMessage());
        }
    }

    $this->info($expired.' server kedaluwarsa berhasil disuspend.');
})->purpose('Suspend server hosting yang sudah melewati masa aktif.');

Schedule::command('zy4:expire-servers')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('zy4:sync-pterodactyl-capacity', function (PterodactylCapacitySyncService $capacitySync): int {
    if (! filled(Setting::value('pterodactyl_url')) || ! filled(Setting::value('pterodactyl_api_key'))) {
        $this->info('Sinkronisasi kapasitas dilewati: API Pterodactyl belum dikonfigurasi.');
        return 0;
    }

    try {
        $nodes = $capacitySync->sync();
        $this->info('Kapasitas server eksternal berhasil disinkronkan untuk '.$nodes.' Node.');

        return 0;
    } catch (Throwable $exception) {
        report($exception);
        $this->error('Sinkronisasi kapasitas Pterodactyl gagal. Snapshot sebelumnya tetap digunakan.');

        return 1;
    }
})->purpose('Refresh reservasi RAM dan disk dari server Pterodactyl di luar ZY4.');

Schedule::command('zy4:sync-pterodactyl-capacity')->everyFiveMinutes()->withoutOverlapping();



Artisan::command('zy4:admin:create {--ensure : Skip prompts when an admin already exists}', function (): void {
    if ($this->option('ensure') && User::query()->where('is_admin', true)->exists()) {
        $this->info('Admin ZY4 sudah tersedia; tidak ada akun baru yang dibuat.');
        return;
    }

    $name = trim((string) $this->ask('Nama admin'));
    while ($name === '') {
        $name = trim((string) $this->ask('Nama admin tidak boleh kosong'));
    }

    $email = strtolower(trim((string) $this->ask('Email admin')));
    while (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = strtolower(trim((string) $this->ask('Email admin tidak valid')));
    }

    $existing = User::query()->where('email', $email)->first();
    if ($existing?->is_admin) {
        $this->info($email.' sudah menjadi administrator.');
        return;
    }

    if ($existing) {
        if (! $this->confirm('Akun '.$email.' sudah ada. Jadikan administrator?', false)) {
            $this->info('Tidak ada perubahan.');
            return;
        }

        $existing->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $this->info('Administrator '.$email.' berhasil dibuat.');
        return;
    }

    $password = (string) $this->secret('Password admin (minimal 12 karakter)');
    while (strlen($password) < 12) {
        $password = (string) $this->secret('Password admin (minimal 12 karakter)');
    }

    $confirmation = (string) $this->secret('Ulangi password admin');
    while (! hash_equals($password, $confirmation)) {
        $this->warn('Password tidak cocok.');
        $confirmation = (string) $this->secret('Ulangi password admin');
    }

    $user = User::create([
        'name' => $name,
        'email' => $email,
        'password' => Hash::make($password),
    ]);
    $user->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

    $this->info('Administrator '.$email.' berhasil dibuat.');
})->purpose('Membuat administrator pertama ZY4 NextPtero.');


Artisan::command('zy4:recover-provisioning {--minutes=15 : Minimum age in minutes before recovery}', function (PterodactylApi $api, WalletService $wallet): void {
    $minutes = max(10, (int) $this->option('minutes'));
    $orders = HostingOrder::query()
        ->where('status', 'provisioning')
        ->where('created_at', '<=', now()->subMinutes($minutes))
        ->get();

    $recovered = 0;
    $refunded = 0;

    foreach ($orders as $order) {
        try {
            $server = $api->findServerByExternalId($order->uuid);
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Tidak dapat memeriksa order '.$order->uuid.'; dibiarkan untuk percobaan berikutnya.');
            continue;
        }

        if ($server) {
            $createdAt = isset($server['created_at']) ? \Illuminate\Support\Carbon::parse($server['created_at']) : now();
            $expiresAt = match ($order->billing_period) {
                'hourly' => $createdAt->copy()->addHour(),
                'daily' => $createdAt->copy()->addDay(),
                'weekly' => $createdAt->copy()->addWeek(),
                'monthly' => $createdAt->copy()->addMonth(),
                'yearly' => $createdAt->copy()->addYear(),
                default => null,
            };

            $order->forceFill([
                'pterodactyl_server_id' => (int) $server['id'],
                'server_identifier' => $server['identifier'],
                'status' => 'active',
                'expires_at' => $expiresAt,
                'provisioning_error' => null,
            ])->save();

            $order->user?->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Server berhasil dipulihkan',
                'message' => 'Server '.$order->server_name.' ditemukan di Pterodactyl dan status pesanan sudah disinkronkan.',
                'url' => route('orders.show', $order),
                'order_id' => $order->id,
                'status' => 'success',
            ]));
            AdminAuditLog::record('hosting_order.recovered', $order, [
                'pterodactyl_server_id' => $server['id'],
                'external_id' => $order->uuid,
            ]);
            $recovered++;
            continue;
        }

        DB::transaction(function () use ($order, $wallet, &$refunded): void {
            $locked = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'provisioning') {
                return;
            }

            $wallet->credit(
                $locked->user,
                (int) $locked->amount,
                'hosting-order-refund-'.$locked->uuid,
                'Refund otomatis dari recovery provisioning yang terhenti',
                'hosting_order',
                $locked->id,
            );

            $locked->forceFill([
                'status' => 'failed',
                'allocation_id' => null,
                'provisioning_error' => 'Provisioning tidak ditemukan di Pterodactyl setelah timeout recovery.',
            ])->save();

            $product = Product::withTrashed()->whereKey($locked->product_id)->lockForUpdate()->first();
            if ($product && $product->stock !== null) {
                $product->increment('stock');
            }

            $locked->user?->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Provisioning dibatalkan dan saldo dikembalikan',
                'message' => 'Order '.$locked->server_name.' tidak ditemukan di Pterodactyl. Saldo telah dikembalikan.',
                'url' => route('orders.show', $locked),
                'order_id' => $locked->id,
                'status' => 'danger',
            ]));
            AdminAuditLog::record('hosting_order.recovery_refunded', $locked, [
                'external_id' => $locked->uuid,
            ]);
            $refunded++;
        }, 3);
    }

    $this->info($recovered.' order dipulihkan; '.$refunded.' order direfund.');
})->purpose('Recover order provisioning yang terhenti setelah timeout.');

Schedule::command('zy4:recover-provisioning')->everyFiveMinutes()->withoutOverlapping();


Artisan::command('zy4:process-queued-orders {--limit=20 : Maximum orders to process in one run}', function (\App\Services\HostingProvisioningService $provisioning): void {
    $limit = min(100, max(1, (int) $this->option('limit')));
    $orders = HostingOrder::query()
        ->where('status', 'queued')
        ->oldest()
        ->limit($limit)
        ->get();

    $processed = 0;
    foreach ($orders as $order) {
        try {
            $result = $provisioning->processQueuedOrder($order);
            if ($result?->status === 'active') {
                $processed++;
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Order '.$order->uuid.' gagal diproses: '.$exception->getMessage());
        }
    }

    $this->info($processed.' queued order berhasil diproses.');
})->purpose('Memproses antrean server saat Allocation tersedia.');

Schedule::command('zy4:process-queued-orders')->everyMinute()->withoutOverlapping();
