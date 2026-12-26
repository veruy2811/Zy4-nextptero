<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer('*', function ($view): void {
            try {
                $values = Setting::query()
                    ->whereIn('key', ['store_name', 'store_tagline', 'support_email', 'support_url'])
                    ->pluck('value', 'key');
            } catch (Throwable) {
                $values = collect();
            }

            $view->with('zy4Brand', [
                'name' => $values->get('store_name') ?: config('app.name', 'ZY4 Hosting'),
                'tagline' => $values->get('store_tagline') ?: 'Cloud hosting untuk project Anda.',
                'support_email' => $values->get('support_email', ''),
                'support_url' => $values->get('support_url', ''),
            ]);
        });
    }
}
