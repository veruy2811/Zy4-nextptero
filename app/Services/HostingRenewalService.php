<?php

namespace App\Services;

use App\Models\HostingOrder;
use App\Models\HostingOrderRenewal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class HostingRenewalService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly PterodactylApi $api,
    ) {}

    public function renew(User $user, HostingOrder $order, string $idempotencyKey): HostingOrderRenewal
    {
        if (! Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages(['renewal' => 'Token perpanjangan tidak valid.']);
        }

        $renewal = DB::transaction(function () use ($user, $order, $idempotencyKey): HostingOrderRenewal {
            $existing = HostingOrderRenewal::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ($existing->order?->user_id !== $user->id) {
                    throw ValidationException::withMessages(['renewal' => 'Token perpanjangan sudah digunakan.']);
                }
                return $existing;
            }

            $locked = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->user_id !== $user->id) {
                abort(404);
            }
            if (! in_array($locked->status, ['active', 'suspended'], true) || ! $locked->expires_at) {
                throw ValidationException::withMessages(['renewal' => 'Server ini tidak dapat diperpanjang.']);
            }
            if (! $locked->product || $locked->product->billing_period === 'lifetime') {
                throw ValidationException::withMessages(['renewal' => 'Paket lifetime tidak memerlukan perpanjangan.']);
            }

            $amount = (int) $locked->product->price;
            $previousExpiry = $locked->expires_at;
            $base = $previousExpiry->isFuture() ? $previousExpiry->copy() : now();
            $newExpiry = $this->addPeriod($base, $locked->billing_period);

            $renewal = HostingOrderRenewal::create([
                'hosting_order_id' => $locked->id,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'previous_expires_at' => $previousExpiry,
                'new_expires_at' => $newExpiry,
                'status' => 'processing',
            ]);

            $this->wallet->debit(
                $user,
                $amount,
                'hosting-renewal-'.$idempotencyKey,
                'Perpanjangan '.$locked->server_name,
                'hosting_order_renewal',
                $renewal->id,
            );

            $locked->forceFill(['expires_at' => $newExpiry])->save();

            return $renewal;
        }, 3);

        if ($renewal->status === 'paid') {
            return $renewal;
        }
        if ($renewal->status === 'failed') {
            throw ValidationException::withMessages(['renewal' => 'Perpanjangan sebelumnya gagal. Silakan buat permintaan baru.']);
        }

        $order = $renewal->order;
        try {
            if ($order->status === 'suspended') {
                $this->api->unsuspendServer((int) $order->pterodactyl_server_id);
                $order->forceFill(['status' => 'active'])->save();
            }

            $renewal->forceFill(['status' => 'paid'])->save();
            $order->user?->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Server berhasil diperpanjang',
                'message' => 'Masa aktif '.$order->server_name.' berhasil diperpanjang sampai '.$renewal->new_expires_at->format('d/m/Y H:i').'.',
                'url' => route('orders.show', $order),
                'order_id' => $order->id,
                'status' => 'success',
            ]));
            return $renewal->refresh();
        } catch (Throwable $exception) {
            DB::transaction(function () use ($renewal, $order, $user, $exception): void {
                $lockedOrder = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $this->wallet->credit(
                    $user,
                    (int) $renewal->amount,
                    'hosting-renewal-refund-'.$renewal->idempotency_key,
                    'Refund perpanjangan gagal',
                    'hosting_order_renewal',
                    $renewal->id,
                );
                $lockedOrder->forceFill([
                    'expires_at' => $renewal->previous_expires_at,
                    'status' => 'suspended',
                ])->save();
                $user->notify(new \App\Notifications\AccountActivityNotification([
                    'title' => 'Perpanjangan gagal',
                    'message' => 'Perpanjangan '.$lockedOrder->server_name.' gagal dan saldo dikembalikan.',
                    'url' => route('orders.show', $lockedOrder),
                    'order_id' => $lockedOrder->id,
                    'status' => 'danger',
                ]));
                $renewal->forceFill([
                    'status' => 'failed',
                    'failure_reason' => mb_substr($exception->getMessage(), 0, 4000),
                ])->save();
            }, 3);

            throw ValidationException::withMessages([
                'renewal' => 'Perpanjangan gagal diproses. Saldo sudah dikembalikan otomatis.',
            ]);
        }
    }

    private function addPeriod($date, string $period)
    {
        return match ($period) {
            'hourly' => $date->copy()->addHour(),
            'daily' => $date->copy()->addDay(),
            'weekly' => $date->copy()->addWeek(),
            'monthly' => $date->copy()->addMonth(),
            'yearly' => $date->copy()->addYear(),
            default => throw ValidationException::withMessages(['renewal' => 'Periode tagihan tidak mendukung perpanjangan.']),
        };
    }
}
