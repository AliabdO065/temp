<?php

namespace App\Providers;

use App\Services\Site;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Site::class);
    }

    public function boot(): void
    {
        foreach (['review' => 30, 'webhook' => 120, 'contact' => 5, 'login' => 8, 'register' => 5, 'forgot' => 5, 'reset' => 8, 'verify' => 3, 'booking' => 10, 'checkout' => 6, 'placement' => 10, 'practice' => 20, 'transfer' => 5, 'language' => 30] as $action => $attempts) {
            RateLimiter::for('academy-'.$action, fn (Request $request) => Limit::perMinute($attempts)->by((string) ($request->user()?->id ?? $request->ip())));
        }

        View::composer('*', function ($view) {
            $view->with('site', app(Site::class));
        });
    }
}
