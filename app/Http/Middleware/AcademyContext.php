<?php

namespace App\Http\Middleware;

use App\Services\Site;
use Closure;
use Illuminate\Http\Request;

class AcademyContext
{
    public function handle(Request $request, Closure $next)
    {
        app(Site::class)->refresh();
        $locale = session('locale', $request->cookie('academy_language', app(Site::class)->get('default_language', 'fr')));
        if (! in_array($locale, ['fr', 'ar', 'en', 'es'])) {
            $locale = 'fr';
        }
        session(['locale' => $locale]);
        if ($request->is('admin', 'admin/*')) {
            $adminLocale = session('admin_locale', 'ar');
            $locale = in_array($adminLocale, ['ar', 'en']) ? $adminLocale : 'ar';
        }
        app()->setLocale($locale);
        if (auth()->check() && ! auth()->user()->active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }
        if ($request->is('admin', 'admin/*') && $request->user()?->isAdmin()) {
            abort_unless(app(Site::class)->adminVisible($request->path()), 404);
        }
        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());
        $response->setVary('Cookie', false);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        if (! app()->environment('production') || $request->is('admin*', 'account*', 'login', 'register', 'forgot-password', 'reset-password*', 'checkout*', 'review/*') || session()->has('review')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        if ($request->is('admin*', 'account*', 'checkout*', 'review/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
