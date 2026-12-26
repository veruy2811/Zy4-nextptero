<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function credit(
        User $user,
        int $amount,
        string $idempotencyKey,
        string $description,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): WalletTransaction {
        return $this->mutate($user, $amount, 'credit', $idempotencyKey, $description, $referenceType, $referenceId);
    }

    public function debit(
        User $user,
        int $amount,
        string $idempotencyKey,
        string $description,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): WalletTransaction {
        return $this->mutate($user, $amount, 'debit', $idempotencyKey, $description, $referenceType, $referenceId);
    }

    private function mutate(
        User $user,
        int $amount,
        string $type,
        string $idempotencyKey,
        string $description,
        ?string $referenceType,
        ?int $referenceId,
    ): WalletTransaction {
        if ($amount < 1 || $idempotencyKey === '' || strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages(['amount' => 'Nominal atau kunci transaksi tidak valid.']);
        }

        return DB::transaction(function () use ($user, $amount, $type, $idempotencyKey, $description, $referenceType, $referenceId): WalletTransaction {
            $existing = WalletTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $this->resolveIdempotentRetry($existing, $user, $amount, $type);
            }

            Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0]);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            // Re-check after taking the wallet lock so concurrent retries cannot double-apply.
            $existing = WalletTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $this->resolveIdempotentRetry($existing, $user, $amount, $type);
            }

            $before = (int) $wallet->balance;
            if ($type === 'debit' && $before < $amount) {
                throw ValidationException::withMessages(['balance' => 'Saldo wallet tidak mencukupi.']);
            }

            $after = $type === 'credit' ? $before + $amount : $before - $amount;
            $wallet->balance = $after;
            if ($type === 'credit') {
                $wallet->lifetime_topups += $amount;
            } else {
                $wallet->lifetime_spent += $amount;
            }
            $wallet->save();

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);
        }, 3);
    }

    private function resolveIdempotentRetry(
        WalletTransaction $existing,
        User $user,
        int $amount,
        string $type,
    ): WalletTransaction {
        if ($existing->wallet?->user_id !== $user->id
            || $existing->type !== $type
            || (int) $existing->amount !== $amount) {
            throw ValidationException::withMessages([
                'transaction' => 'Kunci idempotensi sudah digunakan untuk transaksi yang berbeda.',
            ]);
        }

        return $existing;
    }
}
