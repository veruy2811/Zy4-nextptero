<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\HostingOrder;
use App\Models\HostingOrderRenewal;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class HostingRenewalService
{
    private const RECONCILIATION_MESSAGE = 'Hasil aktivasi renewal belum dapat dipastikan. Saldo tetap ditahan dan sistem akan mencoba rekonsiliasi otomatis.';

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
                if ($existing->order?->user_id !== $user->id || $existing->hosting_order_id !== $order->id) {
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
            $pendingRenewal = HostingOrderRenewal::query()
                ->where('hosting_order_id', $locked->id)
                ->where('status', 'processing')
                ->lockForUpdate()
                ->exists();
            if ($pendingRenewal) {
                throw ValidationException::withMessages(['renewal' => 'Perpanjangan sebelumnya masih diproses. Tunggu rekonsiliasi selesai sebelum mengirim permintaan baru.']);
            }
            if (! $locked->product || $locked->billing_period === 'lifetime') {
                throw ValidationException::withMessages(['renewal' => 'Paket lifetime tidak memerlukan perpanjangan.']);
            }

            $amount = (int) $locked->amount;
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
            }
        } catch (Throwable $exception) {
            if ($this->isAmbiguous($exception) || filled($renewal->failure_reason)) {
                $this->markReconciliationRequired($renewal, $order);

                throw ValidationException::withMessages(['renewal' => self::RECONCILIATION_MESSAGE]);
            }

            $this->refundFailedRenewal($renewal, $order, $exception);

            throw ValidationException::withMessages([
                'renewal' => 'Perpanjangan gagal diproses. Saldo sudah dikembalikan otomatis.',
            ]);
        }

        if ($this->finalizeRenewal($renewal)) {
            $this->notifyPaidRenewal($renewal->refresh(), $order->refresh());
        }

        return $renewal->refresh();
    }

    /**
     * Retry renewals whose remote unsuspend result could not be confirmed.
     * The wallet remains debited until the remote operation is resolved.
     */
    public function recoverPending(int $limit = 20): int
    {
        $renewals = HostingOrderRenewal::query()
            ->where('status', 'processing')
            ->oldest()
            ->limit(min(100, max(1, $limit)))
            ->get();

        $recovered = 0;

        foreach ($renewals as $renewal) {
            $order = $renewal->order;
            if (! $order || ! in_array($order->status, ['active', 'suspended'], true)) {
                continue;
            }

            try {
                if ($order->status === 'suspended') {
                    $this->api->unsuspendServer((int) $order->pterodactyl_server_id);
                }
            } catch (Throwable $exception) {
                if ($this->isAmbiguous($exception) || filled($renewal->failure_reason)) {
                    $this->markReconciliationRequired($renewal, $order);

                    continue;
                }

                $this->refundFailedRenewal($renewal, $order, $exception);

                continue;
            }

            if ($this->finalizeRenewal($renewal)) {
                $renewal->refresh();
                $order->refresh();
                $this->notifyPaidRenewal($renewal, $order);
                $recovered++;
            }
        }

        return $recovered;
    }

    private function finalizeRenewal(HostingOrderRenewal $renewal): bool
    {
        return DB::transaction(function () use ($renewal): bool {
            $lockedRenewal = HostingOrderRenewal::query()
                ->whereKey($renewal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRenewal->status !== 'processing') {
                return false;
            }

            $order = HostingOrder::query()
                ->whereKey($lockedRenewal->hosting_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($order->status, ['active', 'suspended'], true)) {
                return false;
            }

            if ($order->status === 'suspended') {
                $order->forceFill(['status' => 'active'])->save();
            }

            $lockedRenewal->forceFill([
                'status' => 'paid',
                'failure_reason' => null,
            ])->save();

            AdminAuditLog::record('hosting_order.renewal_paid', $order, [
                'renewal_id' => $lockedRenewal->id,
                'amount' => (int) $lockedRenewal->amount,
                'expires_at' => $lockedRenewal->new_expires_at?->toIso8601String(),
            ]);

            return true;
        }, 3);
    }

    private function markReconciliationRequired(HostingOrderRenewal $renewal, HostingOrder $order): void
    {
        DB::transaction(function () use ($renewal, $order): void {
            $locked = HostingOrderRenewal::query()
                ->whereKey($renewal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'processing') {
                return;
            }

            $message = 'Remote unsuspend outcome is ambiguous; automatic reconciliation is pending.';
            if ($locked->failure_reason !== $message) {
                $locked->forceFill(['failure_reason' => $message])->save();
                AdminAuditLog::record('hosting_order.renewal_reconciliation_required', $order, [
                    'renewal_id' => $locked->id,
                    'order_uuid' => $order->uuid,
                ]);
            }
        }, 3);
    }

    private function refundFailedRenewal(
        HostingOrderRenewal $renewal,
        HostingOrder $order,
        Throwable $exception,
    ): void {
        DB::transaction(function () use ($renewal, $order, $exception): void {
            $lockedRenewal = HostingOrderRenewal::query()
                ->whereKey($renewal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRenewal->status !== 'processing') {
                return;
            }

            $lockedOrder = HostingOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $user = $lockedOrder->user;
            if (! $user) {
                return;
            }

            $this->wallet->credit(
                $user,
                (int) $lockedRenewal->amount,
                'hosting-renewal-refund-'.$lockedRenewal->idempotency_key,
                'Refund perpanjangan gagal',
                'hosting_order_renewal',
                $lockedRenewal->id,
            );

            $lockedOrder->forceFill([
                'expires_at' => $lockedRenewal->previous_expires_at,
                'status' => 'suspended',
            ])->save();

            $lockedRenewal->forceFill([
                'status' => 'failed',
                'failure_reason' => mb_substr($exception->getMessage(), 0, 4000),
            ])->save();

            $user->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Perpanjangan gagal',
                'message' => 'Perpanjangan '.$lockedOrder->server_name.' gagal dan saldo dikembalikan.',
                'url' => route('orders.show', $lockedOrder),
                'order_id' => $lockedOrder->id,
                'status' => 'danger',
            ]));

            AdminAuditLog::record('hosting_order.renewal_refunded', $lockedOrder, [
                'renewal_id' => $lockedRenewal->id,
                'amount' => (int) $lockedRenewal->amount,
            ]);
        }, 3);
    }

    private function notifyPaidRenewal(HostingOrderRenewal $renewal, HostingOrder $order): void
    {
        $order->user?->notify(new \App\Notifications\AccountActivityNotification([
            'title' => 'Server berhasil diperpanjang',
            'message' => 'Masa aktif '.$order->server_name.' berhasil diperpanjang sampai '.$renewal->new_expires_at->format('d/m/Y H:i').'.',
            'url' => route('orders.show', $order),
            'order_id' => $order->id,
            'status' => 'success',
        ]));
    }

    private function isAmbiguous(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException
            && $exception->response->serverError();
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
