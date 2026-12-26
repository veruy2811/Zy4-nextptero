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


Artisan::command('zy4:admin:create', function (): void {
    if (User::query()->where('is_admin', true)->exists()) {
        $this->info('Admin ZY4 sudah tersedia; tidak ada akun baru yang dibuat.');
        return;
    }

    $name = trim((string) $this->ask('Nama admin pertama'));
    while ($name === '') {
        $name = trim((string) $this->ask('Nama tidak boleh kosong. Nama admin'));
    }

    $email = strtolower(trim((string) $this->ask('Email admin pertama')));
    while (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = strtolower(trim((string) $this->ask('Email tidak valid. Email admin')));
    }

    $password = (string) $this->secret('Password admin (minimal 12 karakter)');
    while (strlen($password) < 12) {
        $password = (string) $this->secret('Password terlalu pendek. Masukkan minimal 12 karakter');
    }

    $user = User::query()->firstOrNew(['email' => $email]);
    $user->name = $name;
    $user->password = Hash::make($password);
    $user->email_verified_at = now();
    $user->forceFill(['is_admin' => true]);
    $user->save();

    $this->info('Akun admin pertama berhasil disiapkan: '.$email);
})->purpose('Membuat admin pertama ZY4 NextPtero saat instalasi.');
