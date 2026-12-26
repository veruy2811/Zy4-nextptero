<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\HostingOrder;
use App\Services\PterodactylApi;
use App\Models\AdminAuditLog;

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
