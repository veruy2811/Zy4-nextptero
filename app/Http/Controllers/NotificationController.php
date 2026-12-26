<?php
namespace App\Http\Controllers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
class NotificationController extends Controller
{
    public function index(): View {
        return view('notifications.index', ['notifications' => auth()->user()->notifications()->latest()->paginate(25)]);
    }
    public function read(Request $request, string $notification): RedirectResponse {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();
        $url = data_get($item->data, 'url');
        if (is_string($url) && str_starts_with($url, url('/'))) return redirect()->to($url);
        return back();
    }
}
