<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class Site
{
    private ?array $settings = null;

    public function refresh(): void
    {
        $this->settings = null;
    }

    public function settings(): array
    {
        return $this->settings ??= DB::table('site_settings')->pluck('value', 'key')->all();
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->settings()[$key] ?? $default;
    }

    public function text(string $key): string
    {
        return $this->get($key.'_'.app()->getLocale(), $this->get($key.'_fr', '')) ?? '';
    }

    public function stage(): int
    {
        $preview = session('review');
        if (is_array($preview) && ($preview['expires'] ?? 0) > time() && ($preview['version'] ?? '') === $this->get('review_version', '1')) {
            return auth()->user()?->isAdmin() && request()->is('admin', 'admin/*')
                ? min((int) $preview['stage'], (int) $this->get('public_stage', '1'))
                : (int) $preview['stage'];
        }

        return (int) $this->get('public_stage', '1');
    }

    public function adminStage(string $path): int
    {
        return match (true) {
            $path === 'admin', $path === 'admin/settings', str_starts_with($path, 'admin/language/'), str_starts_with($path, 'admin/messages'), str_starts_with($path, 'admin/content/policy') => 1,
            str_starts_with($path, 'admin/content/'), str_starts_with($path, 'admin/materials/'), str_starts_with($path, 'admin/learning/plans') => 2,
            str_starts_with($path, 'admin/students'), str_starts_with($path, 'admin/bookings'), str_starts_with($path, 'admin/availability'), str_starts_with($path, 'admin/blocked'), str_starts_with($path, 'admin/learning/levels'), str_starts_with($path, 'admin/learning/lessons'), str_starts_with($path, 'admin/learning/questions') => 3,
            default => 4,
        };
    }

    public function adminVisible(string $path): bool
    {
        // A signed public review link may restrict a review, never unlock admin modules.
        return min($this->stage(), (int) $this->get('public_stage', '1')) >= $this->adminStage($path);
    }

    public function url(string $page = '', array $params = []): string
    {
        return url('/'.ltrim($page, '/')).($params ? '?'.http_build_query($params) : '');
    }

    public function locales(): array
    {
        return ['fr' => 'Français', 'ar' => 'العربية', 'en' => 'English', 'es' => 'Español'];
    }

    public function translateUrl(string $locale): string
    {
        return url('/language/'.$locale);
    }

    public function whatsapp(): string
    {
        return 'https://wa.me/'.preg_replace('/\D/', '', $this->get('whatsapp', '')).'?text='.rawurlencode(__('academy.whatsapp_message'));
    }

    public function reviewUrl(int $stage): string
    {
        return URL::temporarySignedRoute('review', now()->addDays(7), ['stage' => $stage, 'version' => $this->get('review_version', '1')]);
    }

    public function paymentReady(): bool
    {
        $c = config('academy.paypal');

        return $c['enabled'] && $c['client_id'] && $c['secret'] && $c['webhook_id'] && $c['merchant_id'];
    }
}
