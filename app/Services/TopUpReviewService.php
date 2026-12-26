<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\TopUpRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TopUpReviewService
{
    public function approve(TopUpRequest $request, User $admin): TopUpRequest
    {
        return DB::transaction(function () use ($request, $admin): TopUpRequest {
            $locked = TopUpRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'approved') {
                return $locked;
            }
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Permintaan ini sudah diproses.']);
            }

            app(WalletService::class)->credit(
                $locked->user,
                (int) $locked->amount,
                'topup-request-'.$locked->id,
                'Top up QRIS disetujui',
                'topup_request',
                $locked->id,
            );

            $locked->user->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Top up disetujui',
                'message' => 'Top up Rp'.number_format($locked->amount, 0, ',', '.').' berhasil ditambahkan ke wallet.',
                'url' => route('topups.show', $locked),
                'topup_id' => $locked->id,
                'status' => 'success',
            ]));

            $locked->forceFill([
                'status' => 'approved',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'transaction_reference' => 'TOPUP-'.$locked->id,
            ])->save();

            AdminAuditLog::record('topup.approved', $locked, [
                'amount' => (int) $locked->amount,
                'customer_id' => $locked->user_id,
                'transaction_reference' => $locked->transaction_reference,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function reject(TopUpRequest $request, User $admin, string $reason): TopUpRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['admin_note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($request, $admin, $reason): TopUpRequest {
            $locked = TopUpRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Permintaan ini sudah diproses.']);
            }

            $locked->user->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Top up ditolak',
                'message' => 'Top up Anda ditolak. Alasan: '.$reason,
                'url' => route('topups.show', $locked),
                'topup_id' => $locked->id,
                'status' => 'danger',
            ]));

            $locked->forceFill([
                'status' => 'rejected',
                'admin_note' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            AdminAuditLog::record('topup.rejected', $locked, [
                'amount' => (int) $locked->amount,
                'customer_id' => $locked->user_id,
                'reason' => $reason,
            ]);

            return $locked->refresh();
        }, 3);
    }
}
