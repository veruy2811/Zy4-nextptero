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
        if (is_string($url)) {
            $target = parse_url($url);
            $origin = parse_url(url('/'));
            $sameOrigin = is_array($target)
                && is_array($origin)
                && ! isset($target['user'])
                && ! isset($target['pass'])
                && strtolower((string) ($target['scheme'] ?? '')) === strtolower((string) ($origin['scheme'] ?? ''))
                && strtolower((string) ($target['host'] ?? '')) === strtolower((string) ($origin['host'] ?? ''))
                && (int) ($target['port'] ?? 0) === (int) ($origin['port'] ?? 0);

            if ($sameOrigin) {
                return redirect()->to($url);
            }
        }

        return back();
    }
}
