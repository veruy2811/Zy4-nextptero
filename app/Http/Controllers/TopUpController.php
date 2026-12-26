<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\TopUpRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TopUpController extends Controller
{
    public function index(): View
    {
        return view('topups.index', [
            'requests' => auth()->user()->topUpRequests()->latest()->paginate(15),
            'balance' => (int) (auth()->user()->wallet?->balance ?? 0),
            'transactions' => auth()->user()->wallet?->transactions()->latest()->paginate(20) ?? collect(),
        ]);
    }

    public function create(): View
    {
        return view('topups.create', [
            'qrisConfigured' => filled(Setting::value('qris_image_path')),
            'qrisOwner' => Setting::value('qris_owner_name'),
            'instructions' => Setting::value('qris_instructions'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(filled(Setting::value('qris_image_path')), 503, 'Pembayaran QRIS belum dikonfigurasi admin.');

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:10000', 'max:100000000'],
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'amount.min' => 'Minimal top up Rp10.000.',
            'amount.max' => 'Maksimal top up Rp100.000.000.',
            'proof.required' => 'Bukti pembayaran wajib diunggah.',
            'proof.image' => 'Bukti harus berupa gambar.',
            'proof.mimes' => 'Format bukti harus JPG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran bukti maksimal 5 MB.',
        ]);

        $path = $request->file('proof')->store('topups', 'local');

        try {
            $topup = auth()->user()->topUpRequests()->create([
                'amount' => (int) $validated['amount'],
                'status' => 'pending',
                'proof_path' => $path,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        \App\Models\User::query()->where('is_admin', true)->each(function (\App\Models\User $admin) use ($topup): void {
            $admin->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Top up baru menunggu review',
                'message' => $topup->user->name.' mengirim permintaan top up Rp'.number_format($topup->amount, 0, ',', '.').'.',
                'url' => route('admin.topups.index'),
                'topup_id' => $topup->id,
                'status' => 'warning',
            ]));
        });

        return redirect()->route('topups.show', $topup)->with('status', 'Bukti pembayaran berhasil dikirim. Saldo menunggu verifikasi admin.');
    }

    public function show(TopUpRequest $topup): View
    {
        abort_unless($topup->user_id === auth()->id(), 404);

        return view('topups.show', compact('topup'));
    }

    public function proof(TopUpRequest $topup): StreamedResponse
    {
        abort_unless($topup->user_id === auth()->id(), 404);
        abort_unless(Storage::disk('local')->exists($topup->proof_path), 404);

        return Storage::disk('local')->response($topup->proof_path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function qris(): StreamedResponse
    {
        $path = Setting::value('qris_image_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
