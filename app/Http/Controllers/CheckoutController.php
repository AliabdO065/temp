<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Services\PayPal;
use App\Services\Site;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController
{
    public function show(int $id)
    {
        $course = Content::published()->whereIn('kind', ['course', 'package'])->findOrFail($id);

        return view('checkout', compact('course'));
    }

    public function create(int $id, PayPal $paypal)
    {
        $course = Content::published()->whereIn('kind', ['course', 'package'])->findOrFail($id);
        if ($course->price_minor === 0) {
            DB::table('enrollments')->updateOrInsert(['user_id' => auth()->id(), 'content_id' => $id], ['status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

            return redirect(app(Site::class)->url('account/courses'));
        }abort_unless(app(Site::class)->paymentReady() && $course->price_minor > 0, 422, __('academy.payment_disabled'));
        try {
            $url = $paypal->create(auth()->user(), $course);

            return redirect()->away($url);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withErrors(['payment' => __('academy.payment_failed')]);
        }
    }

    public function complete(Request $r, PayPal $paypal)
    {
        $p = DB::table('payments')->where('reference', $r->query('reference'))->where('user_id', auth()->id())->firstOrFail();
        abort_unless($p->paypal_order_id && hash_equals($p->paypal_order_id, (string) $r->query('token')), 403);
        try {
            $paypal->capture($p);

            return redirect(app(Site::class)->url('account/payments'))->with('success', __('academy.saved'));
        } catch (\Throwable $e) {
            return redirect(app(Site::class)->url('account/payments'))->withErrors(['payment' => __('academy.payment_pending')]);
        }
    }

    public function cancel(Request $r)
    {
        DB::table('payments')->where('reference', $r->query('reference'))->where('user_id', auth()->id())->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);

        return redirect(app(Site::class)->url('account/payments'))->with('success', __('academy.payment_cancelled'));
    }

    public function webhook(Request $r, PayPal $paypal)
    {
        $paypal->webhook($r);

        return response()->json(['ok' => true]);
    }
}
