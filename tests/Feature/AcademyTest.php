<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\User;
use App\Services\AcademyMail;
use App\Services\BookingService;
use App\Services\PayPal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function student(array $data = []): User
    {
        $u = User::create($data + ['name' => 'Test learner', 'email' => uniqid().'@example.test', 'password' => 'Student!2026', 'locale' => 'fr', 'timezone' => 'UTC']);
        $u->forceFill(['email_verified_at' => now(), 'consented_at' => now()])->save();

        return $u;
    }

    private function admin(): User
    {
        $u = $this->student();
        $u->role = 'admin';
        $u->save();

        return $u;
    }

    private function slot(int $hours = 24): int
    {
        return DB::table('lesson_slots')->insertGetId(['starts_at' => now()->addHours($hours)->format('Y-m-d H:i:s'), 'ends_at' => now()->addHours($hours + 1)->format('Y-m-d H:i:s'), 'available' => true]);
    }

    private function bookingData(int $slot): array
    {
        return ['slot_id' => $slot, 'timezone' => 'UTC', 'phone' => '+201000000001'];
    }

    private function payment(): object
    {
        $user = $this->student();
        $course = Content::where('kind', 'course')->first();
        $course->price_minor = 12345;
        $course->save();
        $id = DB::table('payments')->insertGetId(['reference' => '11111111-1111-4111-8111-111111111111', 'user_id' => $user->id, 'content_id' => $course->id, 'paypal_order_id' => 'ORDER-1', 'amount_minor' => 12345, 'currency' => 'CAD', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('payments')->find($id);
    }

    private function order(object $p): array
    {
        return ['id' => 'ORDER-1', 'status' => 'COMPLETED', 'purchase_units' => [['reference_id' => $p->reference, 'payee' => ['merchant_id' => 'MERCHANT'], 'payments' => ['captures' => [['id' => 'CAPTURE-1', 'status' => 'COMPLETED', 'amount' => ['value' => '123.45', 'currency_code' => 'CAD']]]]]]];
    }

    private function paypalReady(): void
    {
        config(['academy.paypal.enabled' => true, 'academy.paypal.client_id' => 'client', 'academy.paypal.secret' => 'secret', 'academy.paypal.webhook_id' => 'webhook', 'academy.paypal.merchant_id' => 'MERCHANT']);
    }

    public function test_order_creation_reuses_pending_reference_and_server_price(): void
    {
        $this->paypalReady();
        $u = $this->student();
        $c = Content::where('kind', 'course')->first();
        $c->price_minor = 12345;
        $c->save();
        Http::fake(['*/v1/oauth2/token' => Http::response(['access_token' => 'token']), '*/v2/checkout/orders' => Http::response(['id' => 'ORDER-NEW', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER-NEW']]])]);
        $s = app(PayPal::class);
        $first = $s->create($u, $c);
        $this->assertSame($first, $s->create($u, $c));
        $this->assertSame(1, DB::table('payments')->count());
        $p = DB::table('payments')->first();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v2/checkout/orders') && $r['purchase_units'][0]['amount']['value'] === '123.45' && $r['purchase_units'][0]['amount']['currency_code'] === 'CAD' && $r->hasHeader('PayPal-Request-Id', $p->reference));
        $this->assertSame(0, DB::table('enrollments')->count());
    }

    public function test_admin_can_review_a_lower_stage_without_losing_admin_access(): void
    {
        $this->actingAs($this->admin());
        $this->get(URL::temporarySignedRoute('review', now()->addHour(), ['stage' => 1, 'version' => '1']))->assertRedirect('/');
        $this->get('/courses')->assertNotFound();
        $this->get('/admin/stages')->assertNotFound();
    }

    public function test_student_cannot_cancel_another_students_booking(): void
    {
        $owner = $this->student();
        $id = app(BookingService::class)->reserve($owner, $this->bookingData($this->slot()));
        $this->actingAs($this->student())->patch('/account/bookings/'.$id.'/cancel')->assertNotFound();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'status' => 'pending']);
    }

    public function test_public_sections_have_distinct_descriptions_and_draft_policy_is_not_in_sitemap(): void
    {
        $descriptions = [];
        foreach (['about', 'courses', 'pricing', 'contact'] as $path) {
            preg_match('/<meta name="description" content="([^"]+)"/', $this->get('/'.$path)->assertOk()->getContent(), $matches);
            $descriptions[] = $matches[1];
        }$this->assertCount(4, array_unique($descriptions));
        $this->get('/sitemap.xml')->assertDontSee('policies/privacy');
    }

    public static function languages(): array
    {
        return [['fr', 'ltr'], ['ar', 'rtl'], ['en', 'ltr']];
    }

    #[DataProvider('languages')]
    public function test_public_pages_and_metadata_are_localized(string $locale, string $dir): void
    {
        foreach (['', 'about', 'courses', 'tcf-preparation', 'resources', 'pricing', 'contact', 'login', 'register', 'policies/privacy'] as $path) {
            $this->withSession(['locale' => $locale])->get('/'.$path)->assertOk()->assertSee('dir="'.$dir.'"', false)->assertSee('lang="'.$locale.'"', false)->assertDontSee('>academy.', false);
        }
    }

    public function test_no_invented_prices_reviews_or_student_statistics_are_seeded(): void
    {
        $this->assertSame(0, Content::whereIn('kind', ['course', 'package'])->whereNotNull('price_minor')->count());
        $this->assertSame(0, Content::where('kind', 'testimonial')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('bookings')->count());
        $this->assertSame(3, Content::where('kind', 'article')->where('status', 'draft')->count());
    }

    public function test_stage_gate_blocks_routes_and_hides_navigation(): void
    {
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '1']);
        $this->get('/')->assertOk()->assertDontSee('href="http://localhost/courses"', false);
        foreach (['/courses', '/resources', '/register', '/account/book'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_signed_review_is_scoped_to_session_and_can_be_revoked(): void
    {
        $this->get('/review/4?stage=4')->assertForbidden();
        $url = URL::temporarySignedRoute('review', now()->addHour(), ['stage' => 2, 'version' => '1']);
        $this->get($url)->assertRedirect('/');
        $this->get('/courses')->assertOk();
        $this->get('/register')->assertNotFound();
        DB::table('site_settings')->where('key', 'review_version')->update(['value' => '2']);
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '1']);
        $this->get('/courses')->assertNotFound();
        $this->get($url)->assertForbidden();
    }

    public function test_expired_review_link_is_rejected(): void
    {
        $url = URL::temporarySignedRoute('review', now()->subMinute(), ['stage' => 4, 'version' => '1']);
        $this->get($url)->assertForbidden();
    }

    public function test_student_cannot_access_administration(): void
    {
        $this->actingAs($this->student());
        foreach (['/admin', '/admin/settings', '/admin/mail', '/admin/stages'] as $path) {
            $this->get($path)->assertForbidden();
        }$this->put('/admin/stages', ['stage' => 1])->assertForbidden();
    }

    public function test_registration_is_real_and_ignores_role_injection(): void
    {
        $this->post('/register', ['name' => 'New learner', 'email' => 'new@example.test', 'password' => 'Student!2026', 'password_confirmation' => 'Student!2026', 'locale' => 'ar', 'timezone' => 'Asia/Bahrain', 'consent' => '1', 'role' => 'admin'])->assertRedirect('/account/placement');
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('student', $user->role);
        $this->assertTrue(Hash::check('Student!2026', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertSame(2, DB::table('mail_deliveries')->where('recipient', $user->email)->count());
        $this->assertSame(0, DB::table('mail_deliveries')->where('status', 'sent')->count());
    }

    public function test_registration_requires_consent_and_password_confirmation(): void
    {
        $this->post('/register', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'Student!2026', 'password_confirmation' => 'wrong', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasErrors(['password', 'consent']);
        $this->assertFalse(User::where('email', 'a@example.test')->exists());
    }

    public function test_email_verification_is_signed_and_bound_to_user(): void
    {
        $u = $this->student();
        $u->email_verified_at = null;
        $u->save();
        $this->actingAs($u);
        $this->get('/account/verify/'.$u->id.'/'.sha1($u->email))->assertForbidden();
        $url = URL::temporarySignedRoute('account.verify', now()->addHour(), ['id' => $u->id, 'hash' => sha1($u->email)]);
        $this->get($url)->assertRedirect('/account');
        $this->assertNotNull($u->fresh()->email_verified_at);
    }

    public function test_unverified_student_cannot_book(): void
    {
        $u = $this->student();
        $u->email_verified_at = null;
        $u->save();
        config(['academy.email_enabled' => true]);
        $this->actingAs($u)->get('/account/book')->assertRedirect('/account/verify');
    }

    public function test_email_confirmation_is_not_required_while_mail_is_disabled(): void
    {
        $u = $this->student();
        $u->email_verified_at = null;
        $u->save();
        config(['academy.email_enabled' => false]);
        $response = $this->actingAs($u)->get('/account/book');
        $this->assertNotSame(url('/account/verify'), $response->headers->get('Location'));
        $this->get('/account')->assertDontSee('/account/verify', false);
    }

    public function test_password_reset_token_is_hashed_single_use_and_localized(): void
    {
        $u = $this->student(['email' => 'reset@example.test', 'locale' => 'ar']);
        $this->post('/forgot-password', ['email' => $u->email])->assertRedirect();
        $delivery = DB::table('mail_deliveries')->where('recipient', $u->email)->first();
        $this->assertSame('ar', $delivery->locale);
        $token = basename(parse_url($delivery->action_url, PHP_URL_PATH));
        $this->assertNotSame($token, DB::table('password_reset_tokens')->value('token'));
        $data = ['email' => $u->email, 'token' => $token, 'password' => 'Changed!2026', 'password_confirmation' => 'Changed!2026'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check('Changed!2026', $u->fresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
    }

    public function test_draft_article_is_not_published_or_indexed(): void
    {
        $a = Content::where('kind', 'article')->first();
        $this->get('/resources/'.$a->slug)->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($a->slug);
    }

    public function test_contact_is_stored_with_consent_and_email_is_held(): void
    {
        $this->withSession(['locale' => 'ar'])->post('/contact', ['name' => 'طالب', 'email' => 'contact@example.test', 'subject' => 'دروس', 'message' => 'أود معرفة التفاصيل', 'consent' => '1'])->assertRedirect();
        $this->assertDatabaseHas('contact_messages', ['email' => 'contact@example.test', 'locale' => 'ar']);
        $this->assertDatabaseHas('mail_deliveries', ['recipient' => 'contact@example.test', 'status' => 'held', 'locale' => 'ar']);
    }

    public function test_whatsapp_qr_follows_the_configured_number(): void
    {
        DB::table('site_settings')->updateOrInsert(['key' => 'whatsapp'], ['value' => '+1 (555) 010-2030']);
        $this->get('/contact')->assertOk()->assertSee('qr-svg', false)->assertSee('qr-card', false);
        $this->actingAs($this->admin())->get('/admin/settings')->assertOk()->assertSee('download="whatsapp-qr.svg"', false);

        DB::table('site_settings')->where('key', 'whatsapp')->update(['value' => '']);
        app(\App\Services\Site::class)->refresh();
        $this->get('/contact')->assertOk()->assertDontSee('qr-card', false);
    }

    public function test_hero_slideshow_uses_uploaded_images_and_can_return_to_defaults(): void
    {
        $this->get('/')->assertOk()->assertSee('images/study.jpg')->assertSee('images/books.jpg')->assertSee('hero-slide is-active', false);
        $settings = DB::table('site_settings')->pluck('value', 'key');
        $payload = ['whatsapp' => '+1 555 010 2030'];
        foreach (['site_name', 'default_language', 'phone', 'email', 'academy_timezone'] as $key) {
            $payload[$key] = $settings[$key] ?? '';
        }
        $payload['phone'] = $payload['phone'] ?: '+1 555 010 2030';
        foreach (['fr', 'ar', 'en', 'es'] as $l) {
            foreach (['hero_title', 'hero_highlight', 'hero_description', 'bio', 'seo_description'] as $k) {
                $payload[$k.'_'.$l] = $settings[$k.'_'.$l] ?? 'Texte';
            }
        }
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/settings', $payload + ['hero_slides' => [UploadedFile::fake()->image('one.jpg', 1600, 900), UploadedFile::fake()->image('two.webp', 1600, 900)]])->assertSessionHasNoErrors();
        $slides = json_decode(DB::table('site_settings')->where('key', 'hero_slides')->value('value'), true);
        try {
            $this->assertCount(2, $slides);
            app(\App\Services\Site::class)->refresh();
            $this->get('/')->assertSee($slides[0])->assertSee($slides[1])->assertDontSee('images/books.jpg');
            $this->actingAs($admin)->put('/admin/settings', $payload + ['hero_slides' => [UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')]])->assertSessionHasErrors('hero_slides.0');
            $this->actingAs($admin)->put('/admin/settings', $payload + ['hero_slides_reset' => 1])->assertSessionHasNoErrors();
            app(\App\Services\Site::class)->refresh();
            $this->get('/')->assertSee('images/books.jpg');
        } finally {
            foreach ($slides as $path) {
                @unlink(public_path($path));
            }
        }
    }

    public function test_honeypot_rejects_contact_without_storing(): void
    {
        $this->post('/contact', ['name' => 'Bot', 'email' => 'bot@example.test', 'subject' => 'x', 'message' => 'x', 'consent' => '1', 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->assertSame(0, DB::table('contact_messages')->count());
    }

    public function test_bookings_are_timezone_aware_and_cannot_be_duplicated(): void
    {
        $slot = $this->slot();
        $service = app(BookingService::class);
        $id = $service->reserve($this->student(), $this->bookingData($slot) + ['notes' => 'first']);
        $this->assertDatabaseHas('bookings', ['id' => $id, 'active_slot_id' => $slot, 'status' => 'pending']);
        try {
            $service->reserve($this->student(), $this->bookingData($slot));
            $this->fail('Duplicate slot accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slot_id', $e->errors());
        }$this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_cancelling_a_booking_releases_the_slot(): void
    {
        $service = app(BookingService::class);
        $slot = $this->slot();
        $id = $service->reserve($this->student(), $this->bookingData($slot));
        $service->update($id, ['status' => 'cancelled']);
        $next = $service->reserve($this->student(), $this->bookingData($slot));
        $this->assertNotSame($id, $next);
        $this->assertSame(1, DB::table('bookings')->whereNotNull('active_slot_id')->count());
    }

    public function test_conflicting_reschedule_preserves_original_booking(): void
    {
        $s = app(BookingService::class);
        $a = $this->slot(24);
        $b = $this->slot(48);
        $first = $s->reserve($this->student(), $this->bookingData($a));
        $s->reserve($this->student(), $this->bookingData($b));
        try {
            $s->update($first, ['slot_id' => $b, 'status' => 'confirmed']);
            $this->fail('Conflict accepted');
        } catch (ValidationException) {
        }$this->assertDatabaseHas('bookings', ['id' => $first, 'slot_id' => $a, 'active_slot_id' => $a]);
    }

    public function test_blocking_a_day_does_not_silently_cancel_a_booking(): void
    {
        $slot = $this->slot();
        $s = app(BookingService::class);
        $s->reserve($this->student(), $this->bookingData($slot));
        $date = Carbon::parse(DB::table('lesson_slots')->find($slot)->starts_at, 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d');
        try {
            $s->block($date, null);
            $this->fail('Blocked reserved date');
        } catch (ValidationException) {
        }$this->assertSame(0, DB::table('blocked_dates')->count());
    }

    public function test_availability_generation_is_idempotent_and_avoids_overlap(): void
    {
        DB::table('availability_rules')->insert(['weekday' => now()->addDay()->isoWeekday(), 'start_time' => '10:00', 'end_time' => '12:00', 'duration_minutes' => 60, 'timezone' => 'Asia/Bahrain', 'active' => true]);
        $s = app(BookingService::class);
        $this->assertSame(4, $s->generate());
        $this->assertSame(0, $s->generate());
        $this->assertSame(4, DB::table('lesson_slots')->count());
    }

    public function test_private_material_cannot_be_downloaded_without_enrollment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('materials/test.txt', 'private lesson');
        $course = Content::where('kind', 'course')->first();
        $id = DB::table('materials')->insertGetId(['content_id' => $course->id, 'title' => 'Private', 'path' => 'materials/test.txt', 'original_name' => 'lesson.txt', 'created_at' => now(), 'updated_at' => now()]);
        $u = $this->student();
        $this->actingAs($u)->get('/account/materials/'.$id)->assertForbidden();
        DB::table('enrollments')->insert(['user_id' => $u->id, 'content_id' => $course->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/account/materials/'.$id)->assertDownload('lesson.txt');
    }

    public function test_receipts_are_not_visible_to_other_students(): void
    {
        $p = $this->payment();
        DB::table('payments')->where('id', $p->id)->update(['status' => 'completed', 'capture_id' => 'CAPTURE', 'paid_at' => now()]);
        $this->actingAs($this->student())->get('/account/receipts/'.$p->id)->assertForbidden();
        $this->actingAs(User::find($p->user_id))->get('/account/receipts/'.$p->id)->assertOk()->assertSee('CAPTURE');
    }

    public function test_disabled_payment_never_creates_order_or_access(): void
    {
        $u = $this->student();
        $course = Content::where('kind', 'course')->first();
        $course->price_minor = 5000;
        $course->save();
        $this->actingAs($u)->post('/checkout/'.$course->id, ['amount' => 1])->assertStatus(422);
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('enrollments')->count());
    }

    public function test_capture_checks_amount_currency_merchant_and_reference(): void
    {
        $p = $this->payment();
        config(['academy.paypal.merchant_id' => 'MERCHANT']);
        $good = $this->order($p);
        foreach (['amount', 'currency', 'merchant', 'reference'] as $field) {
            $bad = $good;
            if ($field === 'amount') {
                $bad['purchase_units'][0]['payments']['captures'][0]['amount']['value'] = '1.00';
            }if ($field === 'currency') {
                $bad['purchase_units'][0]['payments']['captures'][0]['amount']['currency_code'] = 'USD';
            }if ($field === 'merchant') {
                $bad['purchase_units'][0]['payee']['merchant_id'] = 'OTHER';
            }if ($field === 'reference') {
                $bad['purchase_units'][0]['reference_id'] = 'WRONG';
            }try {
                app(PayPal::class)->reconcile($p, $bad);
                $this->fail('Invalid capture accepted');
            } catch (\RuntimeException) {
            }
        }$this->assertSame(0, DB::table('enrollments')->count());
        $this->assertDatabaseHas('payments', ['id' => $p->id, 'status' => 'pending']);
    }

    public function test_repeated_verified_capture_grants_access_only_once(): void
    {
        $p = $this->payment();
        config(['academy.paypal.merchant_id' => 'MERCHANT']);
        $s = app(PayPal::class);
        $s->reconcile($p, $this->order($p));
        $s->reconcile($p, $this->order($p));
        $this->assertSame(1, DB::table('enrollments')->count());
        $this->assertSame(1, DB::table('mail_deliveries')->count());
        $this->assertDatabaseHas('payments', ['id' => $p->id, 'status' => 'completed', 'capture_id' => 'CAPTURE-1']);
    }

    public function test_unverified_webhook_cannot_mutate_a_payment(): void
    {
        $p = $this->payment();
        $this->paypalReady();
        Http::fake(['*/v1/oauth2/token' => Http::response(['access_token' => 'token']), '*/verify-webhook-signature' => Http::response(['verification_status' => 'FAILURE'])]);
        $this->withHeaders(['PAYPAL-AUTH-ALGO' => 'SHA256withRSA', 'PAYPAL-CERT-URL' => 'https://api.paypal.com/cert', 'PAYPAL-TRANSMISSION-ID' => 't', 'PAYPAL-TRANSMISSION-SIG' => 'sig', 'PAYPAL-TRANSMISSION-TIME' => now()->toIso8601String()])->postJson('/paypal/webhook', ['id' => 'EVENT', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['supplementary_data' => ['related_ids' => ['order_id' => 'ORDER-1']]]])->assertStatus(400);
        $this->assertSame(0, DB::table('payment_events')->count());
        $this->assertSame(0, DB::table('enrollments')->count());
    }

    public function test_duplicate_verified_webhook_is_idempotent(): void
    {
        $p = $this->payment();
        $this->paypalReady();
        Http::fake(['*/v1/oauth2/token' => Http::response(['access_token' => 'token']), '*/verify-webhook-signature' => Http::response(['verification_status' => 'SUCCESS']), '*/v2/checkout/orders/ORDER-1' => Http::response($this->order($p))]);
        $data = ['id' => 'EVENT', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['supplementary_data' => ['related_ids' => ['order_id' => 'ORDER-1']]]];
        $this->withHeaders(['PAYPAL-AUTH-ALGO' => 'SHA256withRSA', 'PAYPAL-CERT-URL' => 'https://api.paypal.com/cert', 'PAYPAL-TRANSMISSION-ID' => 't', 'PAYPAL-TRANSMISSION-SIG' => 'sig', 'PAYPAL-TRANSMISSION-TIME' => now()->toIso8601String()]);
        $this->postJson('/paypal/webhook', $data)->assertOk();
        $this->postJson('/paypal/webhook', $data)->assertOk();
        $this->assertSame(1, DB::table('payment_events')->count());
        $this->assertSame(1, DB::table('enrollments')->count());
    }

    public function test_admin_refund_is_verified_against_paypal_before_access_revocation(): void
    {
        $p = $this->payment();
        $this->paypalReady();
        app(PayPal::class)->reconcile($p, $this->order($p));
        $p = DB::table('payments')->find($p->id);
        Http::fake(['*/v1/oauth2/token' => Http::response(['access_token' => 'token']), '*/v2/payments/captures/CAPTURE-1' => Http::response(['status' => 'REFUNDED'])]);
        app(PayPal::class)->refund($p);
        $this->assertDatabaseHas('payments', ['id' => $p->id, 'status' => 'refunded']);
        $this->assertDatabaseHas('enrollments', ['payment_id' => $p->id, 'status' => 'revoked']);
    }

    public function test_setting_secrets_are_not_rendered_to_browser(): void
    {
        $this->actingAs($this->admin())->get('/admin/settings')->assertOk()->assertDontSee('value="secret"', false);
    }

    public function test_admin_settings_and_content_screens_render_in_all_languages(): void
    {
        $this->actingAs($this->admin());
        foreach (['fr', 'ar', 'en'] as $locale) {
            foreach (['', 'content/course', 'content/article', 'content/policy', 'content/course/create', 'students', 'bookings', 'availability', 'payments', 'messages', 'mail', 'settings', 'stages'] as $path) {
                $this->withSession(['locale' => $locale])->get('/admin'.($path ? '/'.$path : ''))->assertOk()->assertDontSee('>academy.', false);
            }
        }
    }

    public function test_mail_disabled_is_honestly_held_not_sent(): void
    {
        $u = $this->student();
        $m = app(AcademyMail::class);
        $id = $m->user($u, 'welcome');
        $this->assertFalse($m->deliver($id));
        $this->assertDatabaseHas('mail_deliveries', ['id' => $id, 'status' => 'held']);
    }

    public function test_language_switch_keeps_the_same_page_and_rejects_external_redirects(): void
    {
        $this->post('/language/ar', ['return' => '/courses?q=TCF'])->assertRedirect('/courses?q=TCF')->assertSessionHas('locale', 'ar')->assertCookie('academy_language', 'ar');
        $this->get('/courses')->assertOk()->assertSee('lang="ar"', false)->assertSee('dir="rtl"', false)->assertHeader('Content-Language', 'ar');
        $this->post('/language/en', ['return' => '//evil.example'])->assertRedirect('/');
        $this->post('/language/de', ['return' => '/'])->assertNotFound();
    }

    public function test_legacy_language_bookmarks_redirect_to_clean_urls(): void
    {
        $this->get('/ar/courses?q=TCF')->assertRedirect('/courses?q=TCF')->assertSessionHas('locale', 'ar');
        $this->get('/fr')->assertRedirect('/')->assertSessionHas('locale', 'fr');
    }

    public function test_clean_pages_generate_no_language_prefixed_navigation_or_provider_urls(): void
    {
        $this->get('/')->assertOk()->assertDontSee('href="http://localhost/fr', false)->assertDontSee('href="http://localhost/ar', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/fr/')->assertDontSee('/ar/');
    }

    public function test_production_registration_waits_for_approved_policies_with_a_form_message(): void
    {
        DB::table('site_settings')->updateOrInsert(['key' => 'legal_approved'], ['value' => '0']);
        app(\App\Services\Site::class)->refresh();
        $this->app['env'] = 'production';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);

        $this->from('/register')->post('/register', ['name' => 'Blocked', 'email' => 'blocked@example.test', 'password' => 'Testing2026x', 'password_confirmation' => 'Testing2026x', 'locale' => 'en', 'timezone' => 'UTC', 'consent' => '1'])
            ->assertRedirect('/register')->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);
    }

    public function test_admin_dashboard_lists_the_launch_steps(): void
    {
        $admin = User::where('role', 'admin')->first() ?? tap($this->student(), fn ($u) => $u->forceFill(['role' => 'admin'])->save());
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('launch-card', false)->assertSee('/admin/learning/methods', false);
    }
}
