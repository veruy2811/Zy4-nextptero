<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\AdminAuditLog;
use App\\Models\\Setting;
use App\\Models\\TopUpRequest;
use App\\Services\\TopUpReviewService;
use Illuminate\\Contracts\\View\\View;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\Validation\\ValidationException;
use Symfony\\Component\\HttpFoundation\\StreamedResponse;

class TopUpController extends Controller
{
    public function index(Request $request): View
    {
        $query = TopUpRequest::with(['user', 'reviewer'])->latest();
        if ($request->filled('status') && in_array($request->input('status'), ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $request->input('status'));
        }

        return view('admin.topups.index', ['requests' => $query->paginate(20)->withQueryString()]);
    }

    public function proof(TopUpRequest $topup): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($topup->proof_path), 404);

        return Storage::disk('local')->response($topup->proof_path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(TopUpRequest $topup, TopUpReviewService $review): RedirectResponse
    {
        $review->approve($topup, auth()->user());

        return redirect()->route('admin.topups.show', $topup)->with('status', 'Top up disetujui. Saldo pelanggan telah diperbarui.');
    }

    public function reject(Request $request, TopUpRequest $topup, TopUpReviewService $review): RedirectResponse
    {
        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['admin_note.required' => 'Alasan penolakan wajib diisi.']);

        $review->reject($topup, auth()->user(), $validated['admin_note']);

        return redirect()->route('admin.topups.show', $topup)->with('status', 'Permintaan top up ditolak.');
    }

    public function show(TopUpRequest $topup): View
    {
        return view('admin.topups.show', compact('topup'));
    }

    public function settings(): View
    {
        return view('admin.topups.settings', [
            'owner' => Setting::value('qris_owner_name', ''),
            'instructions' => Setting::value('qris_instructions', ''),
            'hasQris' => filled(Setting::value('qris_image_path')),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'qris_owner_name' => ['required', 'string', 'max:120'],
            'qris_instructions' => ['nullable', 'string', 'max:2000'],
            'qris_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (! filled(Setting::value('qris_image_path')) && ! $request->hasFile('qris_image')) {
            throw ValidationException::withMessages(['qris_image' => 'Upload gambar QRIS terlebih dahulu.']);
        }

        $oldPath = Setting::value('qris_image_path');
        $newPath = $request->file('qris_image')?->store('qris', 'local');

        Setting::put('qris_owner_name', $validated['qris_owner_name']);
        Setting::put('qris_instructions', $validated['qris_instructions'] ?? null);
        if ($newPath) {
            Setting::put('qris_image_path', $newPath);
        }

        AdminAuditLog::record('qris.settings.updated', null, [
            'owner_name' => $validated['qris_owner_name'],
            'image_replaced' => (bool) $newPath,
        ]);

        if ($newPath && $oldPath && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('status', 'Pengaturan QRIS berhasil disimpan.');
    }
}
