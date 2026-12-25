<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AcademyMail;
use App\Services\Site;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function form(Request $r)
    {
        $mode = $r->route()->defaults['mode'] ?? 'login';
        if (Auth::check() && in_array($mode, ['login', 'register'])) {
            return redirect(app(Site::class)->url(auth()->user()->isAdmin() ? 'admin' : 'account'));
        }

        return view('auth.form', compact('mode'));
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($data + ['active' => true])) {
            throw ValidationException::withMessages(['email' => __('academy.invalid_login')]);
        }$r->session()->regenerate();
        auth()->user()->forceFill(['locale' => app()->getLocale()])->save();

        return redirect(app(Site::class)->url(auth()->user()->isAdmin() ? 'admin' : 'account'));
    }

    public function register(Request $r, AcademyMail $mail)
    {
        if (app()->environment('production') && app(Site::class)->get('legal_approved') !== '1') {
            throw ValidationException::withMessages(['email' => __('academy.legal_launch_block')]);
        }
        $data = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:200|unique:users,email', 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()], 'locale' => 'required|in:fr,ar,en,es', 'timezone' => 'required|timezone:all', 'consent' => 'accepted', 'website' => 'prohibited']);
        $user = User::create(collect($data)->only(['name', 'email', 'password', 'locale', 'timezone'])->all());
        $user->forceFill(['consented_at' => now()])->save();
        Auth::login($user);
        $r->session()->regenerate();
        $r->session()->put('locale', $user->locale);
        $mail->user($user, 'welcome');
        $mail->verify($user);

        return redirect(DB::table('placement_questions')->where('active', true)->exists() ? '/account/placement' : '/account/verify')->with('success', __('academy.sent').(! config('academy.email_enabled') ? ' '.__('academy.mail_held') : ''));
    }

    public function forgot(Request $r, AcademyMail $mail)
    {
        $r->validate(['email' => 'required|email']);
        $user = User::where('email', $r->email)->where('active', true)->first();
        if ($user) {
            $old = DB::table('password_reset_tokens')->where('email', $user->email)->first();
            if (! $old || now()->diffInSeconds(Carbon::parse($old->created_at), true) > 60) {
                $token = Str::random(64);
                DB::table('password_reset_tokens')->updateOrInsert(['email' => $user->email], ['token' => Hash::make($token), 'created_at' => now()]);
                $mail->user($user, 'reset', url('/reset-password/'.$token).'?email='.rawurlencode($user->email));
            }
        }

        return back()->with('success', __('academy.reset_requested'));
    }

    public function resetForm(Request $r, string $token)
    {
        return view('auth.form', ['mode' => 'reset', 'token' => $token, 'email' => $r->query('email')]);
    }

    public function reset(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'token' => 'required|string', 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $ok = DB::transaction(function () use ($data) {
            $row = DB::table('password_reset_tokens')->where('email', $data['email'])->lockForUpdate()->first();
            if (! $row || Carbon::parse($row->created_at)->addHour()->isPast() || ! Hash::check($data['token'], $row->token)) {
                return false;
            }$user = User::where('email', $data['email'])->first();
            if (! $user) {
                return false;
            }$user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
            DB::table('password_reset_tokens')->where('email', $data['email'])->delete();

            return true;
        });
        if (! $ok) {
            throw ValidationException::withMessages(['email' => __('academy.reset_invalid')]);
        }

        return redirect(app(Site::class)->url('login'))->with('success', __('academy.saved'));
    }

    public function verify(Request $r, int $id, string $hash)
    {
        abort_unless(auth()->id() === $id && hash_equals(sha1(auth()->user()->email), $hash), 403);
        auth()->user()->markEmailAsVerified();

        return redirect(app(Site::class)->url('account'))->with('success', __('academy.verified'));
    }

    public function resend(AcademyMail $mail)
    {
        if (! auth()->user()->hasVerifiedEmail()) {
            $mail->verify(auth()->user());
        }

        return back()->with('success', __('academy.sent').(! config('academy.email_enabled') ? ' '.__('academy.mail_held') : ''));
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect(app(Site::class)->url());
    }
}
