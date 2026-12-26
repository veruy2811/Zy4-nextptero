<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\HostingOrder;
use App\Services\PterodactylApi;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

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
