<?php

namespace App\Services;

use App\Models\Content;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PayPal
{
    public function base(): string
    {
        return config('academy.paypal.mode') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function token(): string
    {
        abort_unless(app(Site::class)->paymentReady(), 503, __('academy.payment_disabled'));

        return Http::timeout(20)->asForm()->withBasicAuth(config('academy.paypal.client_id'), config('academy.paypal.secret'))->post($this->base().'/v1/oauth2/token', ['grant_type' => 'client_credentials'])->throw()->json('access_token');
    }

    private function call(string $method, string $path, array $data = [], ?string $id = null): array
    {
        $request = Http::timeout(30)->acceptJson()->withToken($this->token());
        if ($id) {
            $request = $request->withHeaders(['PayPal-Request-Id' => $id]);
        }

        return ($method === 'get' ? $request->get($this->base().$path) : $request->send('POST', $this->base().$path, ['json' => $data ?: new \stdClass]))->throw()->json();
    }

    public function create(User $user, Content $course): string
    {
        abort_unless($course->approved && $course->status === 'published' && $course->price_minor > 0 && in_array($course->currency, ['USD', 'CAD']), 422);
        abort_if(DB::table('enrollments')->where(['user_id' => $user->id, 'content_id' => $course->id, 'status' => 'active'])->exists(), 409);
        $pending = DB::transaction(function () use ($user, $course) {
            if (DB::getDriverName() === 'sqlite') {
                DB::table('schedule_locks')->where('id', 1)->update(['name' => 'instructor']);
            }
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            abort_if(DB::table('enrollments')->where(['user_id' => $user->id, 'content_id' => $course->id, 'status' => 'active'])->exists(), 409);
            $pending = DB::table('payments')->where(['user_id' => $user->id, 'content_id' => $course->id, 'status' => 'pending', 'amount_minor' => $course->price_minor, 'currency' => $course->currency])->where('created_at', '>', now()->subHours(3))->latest('id')->first();
            if (! $pending) {
                $id = DB::table('payments')->insertGetId(['reference' => (string) Str::uuid(), 'user_id' => $user->id, 'content_id' => $course->id, 'amount_minor' => $course->price_minor, 'currency' => $course->currency, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                $pending = DB::table('payments')->find($id);
            }

            return $pending;
        });
        $data = $this->call('post', '/v2/checkout/orders', [
            'intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => $pending->reference, 'custom_id' => $pending->reference, 'payee' => ['merchant_id' => config('academy.paypal.merchant_id')], 'amount' => ['currency_code' => $pending->currency, 'value' => number_format($pending->amount_minor / 100, 2, '.', '')]]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => route('checkout.return', ['reference' => $pending->reference]), 'cancel_url' => route('checkout.cancel', ['reference' => $pending->reference]), 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING']]],
        ], $pending->reference);
        DB::table('payments')->where('id', $pending->id)->update(['paypal_order_id' => $data['id'], 'updated_at' => now()]);
        foreach ($data['links'] ?? [] as $link) {
            if (in_array($link['rel'], ['approve', 'payer-action']) && str_starts_with($link['href'], 'https://') && in_array(parse_url($link['href'], PHP_URL_HOST), ['www.paypal.com', 'www.sandbox.paypal.com'])) {
                return $link['href'];
            }
        }
        throw new \RuntimeException('PayPal approval URL missing');
    }

    public function capture(object $payment): void
    {
        if ($payment->status === 'completed') {
            return;
        }
        try {
            $order = $this->call('post', '/v2/checkout/orders/'.$payment->paypal_order_id.'/capture', [], $payment->reference.'-capture');
        } catch (RequestException $e) {
            $order = $this->call('get', '/v2/checkout/orders/'.$payment->paypal_order_id);
        }
        $this->reconcile($payment, $order);
    }

    public function reconcile(object $payment, array $order): void
    {
        $unit = $order['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];
        $value = $capture['amount']['value'] ?? '';
        if (! preg_match('/^\d+\.\d{2}$/', $value)) {
            throw new \RuntimeException('Invalid capture amount');
        }
        $minor = (int) str_replace('.', '', $value);
        if (($order['id'] ?? '') !== $payment->paypal_order_id || ($unit['reference_id'] ?? '') !== $payment->reference || ($order['status'] ?? '') !== 'COMPLETED' || ($capture['status'] ?? '') !== 'COMPLETED' || $minor !== $payment->amount_minor || ($capture['amount']['currency_code'] ?? '') !== $payment->currency || ($unit['payee']['merchant_id'] ?? '') !== config('academy.paypal.merchant_id') || empty($capture['id'])) {
            throw new \RuntimeException('Unverified PayPal capture');
        }
        $changed = DB::transaction(function () use ($payment, $capture) {
            $p = DB::table('payments')->where('id', $payment->id)->lockForUpdate()->firstOrFail();
            if (in_array($p->status, ['completed', 'refunded'])) {
                return false;
            }
            DB::table('payments')->where('id', $p->id)->update(['status' => 'completed', 'capture_id' => $capture['id'], 'paid_at' => now(), 'updated_at' => now()]);
            DB::table('enrollments')->updateOrInsert(['user_id' => $p->user_id, 'content_id' => $p->content_id], ['payment_id' => $p->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

            return true;
        }, 3);
        if ($changed) {
            $u = User::findOrFail($payment->user_id);
            app(AcademyMail::class)->user($u, 'payment', url('/account/payments'));
        }
    }

    public function webhook(Request $request): void
    {
        abort_unless(app(Site::class)->paymentReady(), 503);
        $event = $request->json()->all();
        abort_unless(is_string($event['id'] ?? null) && is_string($event['event_type'] ?? null), 400);
        $headers = [];
        foreach (['auth-algo', 'cert-url', 'transmission-id', 'transmission-sig', 'transmission-time'] as $key) {
            $headers[str_replace('-', '_', $key)] = $request->header('paypal-'.$key);
            abort_unless($headers[str_replace('-', '_', $key)], 400);
        }
        $verified = $this->call('post', '/v1/notifications/verify-webhook-signature', $headers + ['webhook_id' => config('academy.paypal.webhook_id'), 'webhook_event' => $event]);
        abort_unless(($verified['verification_status'] ?? '') === 'SUCCESS', 400);
        $existing = DB::table('payment_events')->where('event_id', $event['id'])->first();
        if ($existing?->status === 'processed') {
            return;
        }
        DB::table('payment_events')->insertOrIgnore(['event_id' => $event['id'], 'event_type' => $event['event_type'], 'status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        $resource = $event['resource'] ?? [];
        $orderId = $resource['supplementary_data']['related_ids']['order_id'] ?? null;
        $p = $orderId ? DB::table('payments')->where('paypal_order_id', $orderId)->first() : null;
        if ($event['event_type'] === 'PAYMENT.CAPTURE.COMPLETED' && $p) {
            $this->reconcile($p, $this->call('get', '/v2/checkout/orders/'.$orderId));
        }
        if ($event['event_type'] === 'PAYMENT.CAPTURE.REFUNDED') {
            $captureId = $resource['supplementary_data']['related_ids']['capture_id'] ?? null;
            if (! $captureId) {
                foreach ($resource['links'] ?? [] as $link) {
                    if (($link['rel'] ?? '') === 'up') {
                        $captureId = basename(parse_url($link['href'], PHP_URL_PATH));
                    }
                }
            }
            if ($captureId) {
                $p = DB::table('payments')->where('capture_id', $captureId)->first();
                if ($p) {
                    $this->refund($p);
                }
            }
        }
        if ($p && in_array($event['event_type'], ['PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.PENDING'])) {
            DB::table('payments')->where('id', $p->id)->where('status', '!=', 'completed')->where('status', '!=', 'refunded')->update(['status' => $event['event_type'] === 'PAYMENT.CAPTURE.DENIED' ? 'failed' : 'pending', 'updated_at' => now()]);
        }
        DB::table('payment_events')->where('event_id', $event['id'])->update(['payment_id' => $p?->id, 'status' => 'processed', 'updated_at' => now()]);
    }

    public function refund(object $payment): void
    {
        abort_unless($payment->capture_id, 422);
        $capture = $this->call('get', '/v2/payments/captures/'.$payment->capture_id);
        abort_unless(in_array($capture['status'] ?? '', ['REFUNDED', 'PARTIALLY_REFUNDED']), 422);
        DB::transaction(function () use ($payment, $capture) {
            $p = DB::table('payments')->where('id', $payment->id)->lockForUpdate()->firstOrFail();
            DB::table('payments')->where('id', $p->id)->update(['status' => ($capture['status'] === 'REFUNDED' ? 'refunded' : 'partially_refunded'), 'updated_at' => now()]);
            if ($capture['status'] === 'REFUNDED') {
                DB::table('enrollments')->where('payment_id', $p->id)->update(['status' => 'revoked', 'updated_at' => now()]);
            }
        });
    }
}
