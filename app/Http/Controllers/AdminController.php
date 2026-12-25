<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\User;
use App\Services\AcademyMail;
use App\Services\BookingService;
use App\Services\Learning;
use App\Services\PayPal;
use App\Services\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController
{
    public const KINDS = ['course' => 'courses', 'package' => 'packages', 'article' => 'articles', 'faq' => 'faqs', 'testimonial' => 'testimonials', 'policy' => 'policies'];

    private function audit(string $action, ?string $entity = null): void
    {
        DB::table('audit_events')->insert(['user_id' => auth()->id(), 'action' => $action, 'entity' => $entity, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function index()
    {
        $site = app(Site::class);
        $sample = fn (string $table, string $marker) => DB::table($table)->where('active', true)->where('translations', 'like', '%'.$marker.'%')->exists();
        $launch = [
            ['policies', $site->get('legal_approved') === '1', 'admin/content/policy'],
            ['whatsapp', (bool) preg_replace('/\D/', '', (string) $site->get('whatsapp')), 'admin/settings'],
            ['payment_method', DB::table('payment_methods')->where('active', true)->exists(), 'admin/learning/methods'],
            ['plan', DB::table('subscription_plans')->where('active', true)->where('approved', true)->exists(), 'admin/learning/plans'],
            ['real_lessons', ! $sample('learning_lessons', 'Présentez-vous en trois phrases'), 'admin/learning/lessons'],
            ['real_practice', ! $sample('practice_tests', '(تجريبي)'), 'admin/learning/practice'],
            ['email', (bool) config('academy.email_enabled'), null],
        ];

        return view('admin.dashboard', ['launch' => $launch, 'studentCount' => User::where('role', 'student')->count(), 'enrollmentCount' => DB::table('enrollments')->where('status', 'active')->count(), 'bookingCount' => DB::table('bookings')->where('status', 'confirmed')->count(), 'paymentCount' => DB::table('payments')->where('status', 'completed')->count(), 'revenue' => DB::table('payments')->where('status', 'completed')->selectRaw('currency, sum(amount_minor) as total')->groupBy('currency')->get(), 'payments' => DB::table('payments')->latest('id')->limit(5)->get(), 'bookings' => DB::table('bookings')->join('lesson_slots', 'lesson_slots.id', '=', 'bookings.slot_id')->join('users', 'users.id', '=', 'bookings.user_id')->select('bookings.*', 'lesson_slots.starts_at', 'users.name')->latest('bookings.id')->limit(5)->get()]);
    }

    public function contents(string $kind)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return view('admin.contents', ['kind' => $kind, 'items' => Content::where('kind', $kind)->orderBy('sort_order')->latest('id')->get()]);
    }

    public function contentForm(string $kind, ?int $id = null)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $item = $id ? Content::where('kind', $kind)->findOrFail($id) : new Content(['kind' => $kind, 'translations' => [], 'details' => [], 'currency' => 'CAD', 'status' => 'draft', 'sort_order' => 0]);

        return view('admin.content-form', compact('item', 'kind') + ['materials' => $id ? DB::table('materials')->where('content_id', $id)->get() : collect()]);
    }

    public function saveContent(Request $r, string $kind, ?int $id = null)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $item = $id ? Content::where('kind', $kind)->findOrFail($id) : new Content(['kind' => $kind]);
        $rules = ['slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:100', Rule::unique('contents')->ignore($item->id)], 'status' => 'required|in:draft,published,archived', 'approved' => 'sometimes|boolean', 'price' => 'nullable|numeric|between:0,99999.99|regex:/^\d+(\.\d{1,2})?$/', 'currency' => 'required|in:CAD,USD', 'skill' => 'required|in:all,listening,reading,speaking,writing', 'course_type' => 'required|in:individual,preparation,coaching', 'format' => 'required|in:online', 'sort_order' => 'required|integer|between:0,999', 'image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:4096', 'permission' => 'sometimes|boolean'];
        foreach (['fr', 'ar', 'en', 'es'] as $l) {
            $rules['translations.'.$l.'.title'] = ($l === 'es' ? 'nullable' : 'required').'|string|max:200';
            foreach (['excerpt', 'body', 'objectives', 'syllabus', 'audience', 'level', 'duration'] as $field) {
                $rules['translations.'.$l.'.'.$field] = 'nullable|string|max:12000';
            }
        }
        $data = $r->validate($rules);
        if (empty($data['translations']['es']['title'])) {
            if (isset($item->translations['es'])) {
                $data['translations']['es'] = $item->translations['es'];
            } else {
                unset($data['translations']['es']);
            }
        }
        $data['approved'] = $r->boolean('approved');
        if ($kind === 'testimonial' && $data['approved'] && ! $r->boolean('permission')) {
            throw ValidationException::withMessages(['permission' => __('academy.review_note')]);
        }
        if ($kind === 'policy' && $item->exists) {
            $data['slug'] = $item->slug;
        }
        $price = $data['price'] ?? null;
        $parts = explode('.', (string) $price);
        $data['price_minor'] = $price === null ? null : ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
        unset($data['price'],$data['permission'],$data['image']);
        $data['details'] = array_merge($item->details ?? [], ['publication_permission' => $kind === 'testimonial' ? $r->boolean('permission') : false]);
        $item->fill($data);
        if ($r->hasFile('image')) {
            $f = $r->file('image');
            $filename = bin2hex(random_bytes(16)).'.'.$f->extension();
            $f->move(public_path('images/uploads'), $filename);
            $item->image = 'images/uploads/'.$filename;
        }
        if ($item->status === 'published' && ! $item->published_at) {
            $item->published_at = now();
        }$item->save();
        $this->audit('content.saved', $item->id);

        return redirect(app(Site::class)->url('admin/content/'.$kind))->with('success', __('academy.saved'));
    }

    public function deleteContent(string $kind, int $id)
    {
        $item = Content::where('kind', $kind)->findOrFail($id);
        abort_if($kind === 'policy', 422);
        if (DB::table('payments')->where('content_id', $id)->exists() || DB::table('bookings')->where('content_id', $id)->exists() || DB::table('enrollments')->where('content_id', $id)->exists()) {
            return back()->withErrors(['content' => __('academy.archive_notice')]);
        }$item->delete();
        $this->audit('content.deleted', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function uploadMaterial(Request $r, int $id)
    {
        $c = Content::whereIn('kind', ['course', 'package'])->findOrFail($id);
        $data = $r->validate(['title' => 'required|string|max:160', 'file' => 'required|file|mimes:pdf,txt|max:10240']);
        $path = $r->file('file')->store('materials', 'local');
        DB::table('materials')->insert(['content_id' => $id, 'title' => $data['title'], 'path' => $path, 'original_name' => $r->file('file')->getClientOriginalName(), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit('material.uploaded', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function deleteMaterial(int $id)
    {
        $m = DB::table('materials')->find($id);
        abort_unless($m, 404);
        Storage::disk('local')->delete($m->path);
        DB::table('materials')->where('id', $id)->delete();
        $this->audit('material.deleted', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function students(Request $r)
    {
        $q = User::where('role', 'student');
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->string('q').'%')->orWhere('email', 'like', '%'.$r->string('q').'%'));
        }

        return view('admin.students', ['students' => $q->latest('id')->paginate(20)]);
    }

    public function student(int $id)
    {
        $student = User::where('role', 'student')->findOrFail($id);

        return view('admin.student', compact('student') + ['subscriptions' => app(Learning::class)->subscriptions($id), 'attempts' => DB::table('placement_attempts')->where('user_id', $id)->whereNotNull('completed_at')->latest('id')->get(), 'enrollments' => DB::table('enrollments')->where('user_id', $id)->get(), 'bookings' => DB::table('bookings')->where('user_id', $id)->get(), 'payments' => DB::table('payments')->where('user_id', $id)->get()]);
    }

    public function studentStatus(int $id)
    {
        $s = User::where('role', 'student')->findOrFail($id);
        $s->active = ! $s->active;
        $s->save();
        $this->audit('student.access', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function bookings()
    {
        return view('admin.bookings', ['bookings' => DB::table('bookings')->join('users', 'users.id', '=', 'bookings.user_id')->join('lesson_slots', 'lesson_slots.id', '=', 'bookings.slot_id')->select('bookings.*', 'users.name', 'users.email', 'lesson_slots.starts_at', 'lesson_slots.ends_at')->orderBy('lesson_slots.starts_at')->paginate(30), 'slots' => DB::table('lesson_slots')->where('starts_at', '>', now())->where('available', true)->orderBy('starts_at')->limit(150)->get()]);
    }

    public function bookingStatus(Request $r, int $id, BookingService $service)
    {
        $data = $r->validate(['status' => 'required|in:pending,confirmed,cancelled,completed', 'slot_id' => 'required|integer|exists:lesson_slots,id', 'meeting_url' => 'nullable|url:https|max:500']);
        if (! empty($data['meeting_url'])) {
            abort_unless(preg_match('/(^|\.)(zoom\.us|zoom\.com)$/i', parse_url($data['meeting_url'], PHP_URL_HOST)) || parse_url($data['meeting_url'], PHP_URL_HOST) === 'meet.google.com', 422);
        }$service->update($id, $data);
        $this->audit('booking.updated', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function availability()
    {
        return view('admin.availability', ['rules' => DB::table('availability_rules')->get(), 'blocked' => DB::table('blocked_dates')->orderBy('date')->get(), 'slots' => DB::table('lesson_slots')->where('starts_at', '>', now())->orderBy('starts_at')->limit(60)->get()]);
    }

    public function saveAvailability(Request $r)
    {
        $data = $r->validate(['weekday' => 'required|integer|between:1,7', 'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i|after:start_time', 'duration_minutes' => 'required|integer|between:15,180', 'timezone' => 'required|timezone:all']);
        $data['active'] = true;
        DB::table('availability_rules')->insert($data);
        $this->audit('schedule.rule');

        return back()->with('success', __('academy.saved'));
    }

    public function deleteRule(int $id)
    {
        DB::table('availability_rules')->where('id', $id)->delete();

        return back()->with('success', __('academy.saved'));
    }

    public function generate(BookingService $service)
    {
        $service->generate();

        return back()->with('success', __('academy.saved'));
    }

    public function block(Request $r, BookingService $service)
    {
        $data = $r->validate(['date' => 'required|date_format:Y-m-d', 'reason' => 'nullable|string|max:150']);
        $service->block($data['date'], $data['reason'] ?? null);

        return back()->with('success', __('academy.saved'));
    }

    public function unblock(int $id)
    {
        DB::table('blocked_dates')->where('id', $id)->delete();

        return back()->with('success', __('academy.saved'));
    }

    public function payments(Request $r)
    {
        $q = DB::table('payments')->join('users', 'users.id', '=', 'payments.user_id')->select('payments.*', 'users.email', 'users.name');
        if ($r->filled('status')) {
            $q->where('payments.status', $r->string('status'));
        }

        return view('admin.payments', ['payments' => $q->latest('payments.id')->paginate(30)]);
    }

    public function payment(int $id)
    {
        return view('admin.payment', ['payment' => DB::table('payments')->find($id), 'events' => DB::table('payment_events')->where('payment_id', $id)->get()]);
    }

    public function refund(int $id, PayPal $paypal)
    {
        $p = DB::table('payments')->find($id);
        abort_unless($p, 404);
        try {
            $paypal->refund($p);
        } catch (\Throwable $e) {
            return back()->withErrors(['payment' => __('academy.payment_failed')]);
        }$this->audit('payment.refund_verified', $id);

        return back()->with('success', __('academy.saved'));
    }

    public function csv()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Reference', 'Amount', 'Currency', 'Status', 'PayPal Order', 'Capture', 'Paid at']);
            DB::table('payments')->orderBy('id')->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $p) {
                    fputcsv($out, array_map(fn ($v) => preg_match('/^[=+@-]/', (string) $v) ? "'".$v : $v, [$p->reference, number_format($p->amount_minor / 100, 2, '.', ''), $p->currency, $p->status, $p->paypal_order_id, $p->capture_id, $p->paid_at]));
                }
            });
            fclose($out);
        }, 'payments.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function messages()
    {
        return view('admin.messages', ['messages' => DB::table('contact_messages')->latest('id')->paginate(20)]);
    }

    public function deleteMessage(int $id)
    {
        DB::table('contact_messages')->where('id', $id)->delete();

        return back()->with('success', __('academy.saved'));
    }

    public function mail()
    {
        return view('admin.mail', ['deliveries' => DB::table('mail_deliveries')->latest('id')->paginate(20)]);
    }

    public function retryMail(int $id, AcademyMail $mail)
    {
        $success = $mail->deliver($id);

        return back()->with('success', $success ? __('academy.sent_status') : __('academy.mail_held'));
    }

    public function settings()
    {
        return view('admin.settings');
    }

    public function saveSettings(Request $r)
    {
        $rules = ['site_name' => 'required|string|max:100', 'primary_domain' => 'nullable|url:https|max:160', 'default_language' => 'required|in:fr,ar,en,es', 'phone' => 'required|string|max:35', 'whatsapp' => 'required|regex:/^[+\d\s()-]{7,30}$/', 'email' => 'required|email|max:200', 'academy_timezone' => 'required|timezone:all', 'legal_approved' => 'sometimes|boolean', 'search_console' => 'nullable|regex:/^[a-zA-Z0-9_-]+$/|max:150', 'instructor_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096', 'logo_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048', 'hero_slides' => 'nullable|array|max:5', 'hero_slides.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096', 'hero_slides_reset' => 'sometimes|boolean'];
        foreach (['facebook', 'instagram', 'youtube', 'tiktok'] as $s) {
            $rules[$s.'_url'] = 'nullable|url:https|max:250';
        }
        foreach (['fr', 'ar', 'en', 'es'] as $l) {
            foreach (['hero_title', 'hero_highlight', 'hero_description', 'bio', 'seo_description'] as $k) {
                $rules[$k.'_'.$l] = ($l === 'es' ? 'nullable' : 'required').'|string|max:1500';
            }
        }
        $data = $r->validate($rules);
        unset($data['instructor_image'], $data['logo_image'], $data['hero_slides'], $data['hero_slides_reset']);
        if ($r->hasFile('hero_slides')) {
            $slides = [];
            foreach ($r->file('hero_slides') as $file) {
                $name = bin2hex(random_bytes(16)).'.'.$file->extension();
                $file->move(public_path('images/uploads'), $name);
                $slides[] = 'images/uploads/'.$name;
            }
            $data['hero_slides'] = json_encode($slides);
        } elseif ($r->boolean('hero_slides_reset')) {
            $data['hero_slides'] = '';
        }
        if ($r->hasFile('logo_image')) {
            $file = $r->file('logo_image');
            $name = bin2hex(random_bytes(16)).'.'.$file->extension();
            $file->move(public_path('images/uploads'), $name);
            $data['logo_image'] = 'images/uploads/'.$name;
        }
        $data['legal_approved'] = $r->boolean('legal_approved') ? '1' : '0';
        if ($data['legal_approved'] === '1' && Content::where('kind', 'policy')->where('approved', false)->exists()) {
            throw ValidationException::withMessages(['legal_approved' => __('academy.legal_launch_block')]);
        }
        if ($r->hasFile('instructor_image')) {
            $f = $r->file('instructor_image');
            $name = bin2hex(random_bytes(16)).'.'.$f->extension();
            $f->move(public_path('images/uploads'), $name);
            $data['instructor_image'] = 'images/uploads/'.$name;
        }
        DB::transaction(function () use ($data) {
            foreach ($data as $k => $v) {
                DB::table('site_settings')->updateOrInsert(['key' => $k], ['value' => $v ?? '']);
            }
        });
        $this->audit('settings.updated');

        return back()->with('success', __('academy.saved'));
    }

    public function stages()
    {
        return view('admin.stages');
    }

    public function saveStage(Request $r)
    {
        $data = $r->validate(['stage' => 'required|integer|between:1,4']);
        DB::table('site_settings')->updateOrInsert(['key' => 'public_stage'], ['value' => (string) $data['stage']]);
        $this->audit('stage.changed', (string) $data['stage']);

        return back()->with('success', __('academy.saved'));
    }

    public function revoke()
    {
        DB::table('site_settings')->updateOrInsert(['key' => 'review_version'], ['value' => bin2hex(random_bytes(8))]);

        return back()->with('success', __('academy.saved'));
    }
}
