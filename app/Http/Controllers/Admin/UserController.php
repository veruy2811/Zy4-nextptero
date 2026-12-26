<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query()->with('wallet')->withCount(['hostingOrders', 'topUpRequests'])->latest();
        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->string('q')->toString()).'%';
            $query->where(fn ($builder) => $builder->where('name', 'like', $term)->orWhere('email', 'like', $term));
        }

        return view('admin.users.index', ['users' => $query->paginate(25)->withQueryString()]);
    }

    public function show(User $user): View
    {
        return view('admin.users.show', [
            'customer' => $user->load('wallet'),
            'transactions' => $user->wallet?->transactions()->latest()->paginate(20) ?? collect(),
            'orders' => $user->hostingOrders()->latest()->limit(10)->get(),
            'topups' => $user->topUpRequests()->latest()->limit(10)->get(),
        ]);
    }

    public function adjustWallet(Request $request, User $user, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $key = 'admin-wallet-'.$user->id.'-'.Str::uuid();
        if ($data['direction'] === 'credit') {
            $wallet->credit($user, (int) $data['amount'], $key, $data['reason'], 'admin_adjustment', auth()->id());
        } else {
            $wallet->debit($user, (int) $data['amount'], $key, $data['reason'], 'admin_adjustment', auth()->id());
        }

        AdminAuditLog::record('admin.wallet.adjusted', $user, [
            'direction' => $data['direction'],
            'amount' => (int) $data['amount'],
            'reason' => $data['reason'],
            'target_user_id' => $user->id,
        ]);

        return back()->with('status', 'Saldo pelanggan berhasil disesuaikan dan tercatat di ledger.');
    }
}
