<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Services\AcademyMail;
use App\Services\BookingService;
use App\Services\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StudentController
{
    public function index()
    {
        return view('student.dashboard', ['enrollments' => $this->enrollments(), 'bookings' => $this->bookings(), 'payments' => DB::table('payments')->where('user_id', auth()->id())->latest('id')->get()]);
    }

    private function enrollments()
    {
        return DB::table('enrollments')->where('user_id', auth()->id())->get()->map(function ($e) {
            $e->course = Content::find($e->content_id);
            $e->materials = $e->status === 'active' ? DB::table('materials')->where('content_id', $e->content_id)->get() : collect();

            return $e;
        });
    }

    private function bookings()
    {
        return DB::table('bookings')->join('lesson_slots', 'lesson_slots.id', '=', 'bookings.slot_id')->where('bookings.user_id', auth()->id())->select('bookings.*', 'lesson_slots.starts_at', 'lesson_slots.ends_at')->orderByDesc('lesson_slots.starts_at')->get();
    }

    public function courses()
    {
        return view('student.courses', ['enrollments' => $this->enrollments()]);
    }

    public function lessons()
    {
        return view('student.bookings', ['bookings' => $this->bookings()]);
    }

    public function payments()
    {
        return view('student.payments', ['payments' => DB::table('payments')->where('user_id', auth()->id())->latest('id')->get()]);
    }

    public function booking(Request $r)
    {
        $zone = $r->query('timezone', auth()->user()->timezone);
        abort_unless(in_array($zone, timezone_identifiers_list()), 422);
        $slots = DB::table('lesson_slots')->where('available', true)->where('starts_at', '>', now())->whereNotIn('id', DB::table('bookings')->whereNotNull('active_slot_id')->pluck('active_slot_id'))->orderBy('starts_at')->limit(100)->get();

        return view('student.booking', ['slots' => $slots, 'zone' => $zone, 'courses' => Content::published()->whereIn('kind', ['course', 'package'])->orderBy('sort_order')->get()]);
    }

    public function reserve(Request $r, BookingService $booking)
    {
        $data = $r->validate(['slot_id' => 'required|integer|exists:lesson_slots,id', 'content_id' => 'nullable|integer|exists:contents,id', 'timezone' => 'required|timezone:all', 'phone' => 'required|string|max:30', 'notes' => 'nullable|string|max:1000']);
        if (! empty($data['content_id'])) {
            abort_unless(Content::published()->whereIn('kind', ['course', 'package'])->whereKey($data['content_id'])->exists(), 422);
        }if (! empty($data['content_id'])) {
            $product = Content::find($data['content_id']);
            if ($product->price_minor > 0 && ! DB::table('enrollments')->where(['user_id' => auth()->id(), 'content_id' => $product->id, 'status' => 'active'])->exists()) {
                throw ValidationException::withMessages(['content_id' => __('academy.no_paid_access')]);
            }
        }$booking->reserve(auth()->user(), $data);

        return redirect(app(Site::class)->url('account/bookings'))->with('success', __('academy.booking_saved').(! config('academy.email_enabled') ? ' '.__('academy.mail_held') : ''));
    }

    public function cancel(int $id, BookingService $service)
    {
        $b = DB::table('bookings')->where('id', $id)->where('user_id', auth()->id())->firstOrFail();
        abort_unless(in_array($b->status, ['pending', 'confirmed']), 422);
        $service->update($id, ['status' => 'cancelled']);

        return back()->with('success', __('academy.saved'));
    }

    public function profile()
    {
        return view('student.profile');
    }

    public function saveProfile(Request $r)
    {
        $u = auth()->user();
        $data = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:200|unique:users,email,'.$u->id, 'locale' => 'required|in:fr,ar,en,es', 'timezone' => 'required|timezone:all', 'current_password' => 'required|current_password', 'password' => ['nullable', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $emailChanged = $u->email !== $data['email'];
        if (empty($data['password'])) {
            unset($data['password']);
        }unset($data['current_password']);
        $u->fill($data);
        if ($emailChanged) {
            $u->email_verified_at = null;
        }$u->save();
        if ($emailChanged) {
            app(AcademyMail::class)->verify($u);
        }

        return redirect('/account/profile')->with('success', __('academy.saved'));
    }

    public function deleteProfile(Request $r)
    {
        $r->validate(['current_password' => 'required|current_password']);
        $u = auth()->user();
        abort_if($u->isAdmin(), 403);
        DB::transaction(function () use ($u) {
            DB::table('bookings')->where('user_id', $u->id)->whereIn('status', ['pending', 'confirmed'])->update(['status' => 'cancelled', 'active_slot_id' => null, 'phone' => null, 'notes' => null, 'meeting_url' => null]);
            DB::table('bookings')->where('user_id', $u->id)->update(['phone' => null, 'notes' => null, 'meeting_url' => null]);
            DB::table('subscriptions')->where('user_id', $u->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('placement_attempts')->where('user_id', $u->id)->delete();
            DB::table('password_reset_tokens')->where('email', $u->email)->delete();
            DB::table('contact_messages')->where('email', $u->email)->delete();
            DB::table('mail_deliveries')->where('recipient', $u->email)->delete();
            $u->forceFill(['name' => 'Deleted account', 'email' => 'deleted-'.$u->id.'@invalid.test', 'password' => Hash::make(bin2hex(random_bytes(32))), 'active' => false, 'remember_token' => null])->save();
        });
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect(app(Site::class)->url())->with('success', __('academy.account_deleted'));
    }

    public function material(int $id)
    {
        $m = DB::table('materials')->find($id);
        abort_unless($m, 404);
        abort_unless(auth()->user()->isAdmin() || DB::table('enrollments')->where(['user_id' => auth()->id(), 'content_id' => $m->content_id, 'status' => 'active'])->exists(), 403);
        abort_unless(Storage::disk('local')->exists($m->path), 404);

        return Storage::disk('local')->download($m->path, $m->original_name);
    }

    public function receipt(int $id)
    {
        $p = DB::table('payments')->where('id', $id)->firstOrFail();
        abort_unless(auth()->user()->isAdmin() || $p->user_id === auth()->id(), 403);
        abort_unless(in_array($p->status, ['completed', 'refunded', 'partially_refunded']), 404);

        return response()->view('student.receipt', ['payment' => $p, 'course' => Content::find($p->content_id)])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'private, no-store');
    }
}
