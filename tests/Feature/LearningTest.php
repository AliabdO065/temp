<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Learning;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
    }

    private function user(bool $admin = false): User
    {
        $user = User::create(['name' => 'Learning test', 'email' => uniqid().'@example.test', 'password' => 'Testing!2026', 'locale' => 'en', 'timezone' => 'UTC']);
        $user->forceFill(['role' => $admin ? 'admin' : 'student', 'email_verified_at' => now()])->save();

        return $user;
    }

    private function translations(): array
    {
        return array_fill_keys(['ar', 'en', 'fr', 'es'], ['title' => 'Practice plan', 'body' => 'Original content', 'A' => 'one', 'B' => 'two', 'C' => 'three', 'D' => 'four']);
    }

    private function requestTransfer(User $user): int
    {
        DB::table('payment_methods')->where('id', 1)->update(['active' => true, 'account_details' => 'TEST ONLY - NO REAL PAYMENT']);
        $this->actingAs($user)->post('/account/subscribe/1', ['method_id' => 1, 'payer_name' => 'Test sender', 'proof' => UploadedFile::fake()->image('receipt.png'), 'acknowledge' => 1, 'amount_minor' => 1, 'duration_days' => 999, 'level_ids' => [6]])->assertRedirect('/account/subscriptions');

        return DB::table('transfer_requests')->latest('id')->value('id');
    }

    public function test_spanish_public_pages_have_localized_ui_and_no_locale_in_navigation(): void
    {
        $this->post('/language/es', ['return' => '/courses'])->assertRedirect('/courses')->assertSessionHas('locale', 'es');
        foreach (['', 'about', 'courses', 'pricing', 'subscriptions', 'resources', 'contact', 'register', 'login', 'policies/privacy'] as $path) {
            $this->get('/'.$path)->assertOk()->assertSee('lang="es"', false)->assertDontSee('>academy.', false)->assertDontSee('>learning.', false)->assertDontSee('href="http://localhost/es/', false);
        }
        $this->get('/courses')->assertSee('Preparación completa TCF Canada');
        $this->assertSame(array_diff(array_keys(require lang_path('en/academy.php')), array_keys(require lang_path('es/academy.php'))), []);
    }

    public function test_admin_language_is_independent_and_only_arabic_or_english(): void
    {
        $this->actingAs($this->user(true))->withSession(['locale' => 'es'])->get('/admin')->assertOk()->assertSee('lang="ar"', false);
        $this->post('/admin/language/en')->assertRedirect()->assertSessionHas('admin_locale', 'en');
        $this->get('/admin/features')->assertOk()->assertSee('lang="en"', false);
        $this->get('/')->assertOk()->assertSee('lang="es"', false);
        $this->post('/admin/language/fr')->assertNotFound();
    }

    public function test_all_new_admin_and_student_screens_render(): void
    {
        $this->actingAs($this->user(true));
        foreach (['ar', 'en'] as $locale) {
            foreach (['features', 'stages', 'transfers', 'learning/levels', 'learning/levels/1/edit', 'learning/lessons', 'learning/lessons/create', 'learning/lessons/1/edit', 'learning/plans', 'learning/plans/create', 'learning/questions', 'learning/questions/create', 'learning/methods', 'learning/methods/1/edit'] as $path) {
                $this->withSession(['admin_locale' => $locale])->get('/admin/'.$path)->assertOk()->assertDontSee('>learning.', false);
            }
        }
        $this->actingAs($this->user());
        foreach (['ar', 'en', 'fr', 'es'] as $locale) {
            foreach (['learning', 'placement', 'subscriptions', 'subscribe/1'] as $path) {
                $this->withSession(['locale' => $locale])->get('/account/'.$path)->assertOk()->assertDontSee('>learning.', false);
            }
        }
    }

    public function test_placement_is_server_graded_and_recommends_level_without_unlocking(): void
    {
        $u = $this->user();
        $this->actingAs($u)->get('/account/placement')->assertOk()->assertDontSee('correct_answer');
        $attempt = DB::table('placement_attempts')->first();
        $answers = [];
        foreach (json_decode($attempt->questions_snapshot) as $q) {
            $answers[$q->id] = $q->correct_answer;
        }
        $this->post('/account/placement', ['attempt_id' => $attempt->id, 'answers' => $answers, 'score' => 0])->assertRedirect('/account/learning');
        $this->assertDatabaseHas('placement_attempts', ['id' => $attempt->id, 'percentage' => 100, 'level_id' => 6]);
        $this->get('/account/learning')->assertOk()->assertSee('100%');
        $this->get('/account/levels/6')->assertForbidden();
        $this->post('/account/placement', ['attempt_id' => $attempt->id, 'answers' => array_fill_keys(array_keys($answers), 'A')])->assertRedirect('/account/learning');
        $this->assertDatabaseHas('placement_attempts', ['id' => $attempt->id, 'percentage' => 100]);
    }

    public function test_placement_snapshots_survive_question_deletion_and_reject_foreign_or_missing_answers(): void
    {
        $a = $this->user();
        $b = $this->user();
        $attempt = app(Learning::class)->start($a);
        $this->actingAs($b)->post('/account/placement', ['attempt_id' => $attempt->id, 'answers' => [1 => 'A']])->assertNotFound();
        $this->actingAs($a)->post('/account/placement', ['attempt_id' => $attempt->id, 'answers' => [1 => 'A']])->assertSessionHasErrors('answers');
        $answers = [];
        foreach (json_decode($attempt->questions_snapshot) as $q) {
            $answers[$q->id] = $q->correct_answer;
        }
        DB::table('placement_questions')->delete();
        $this->post('/account/placement', ['attempt_id' => $attempt->id, 'answers' => $answers])->assertRedirect('/account/learning');
        $this->assertDatabaseHas('placement_attempts', ['id' => $attempt->id, 'percentage' => 100]);
    }

    public function test_transfer_snapshots_price_levels_and_duration_and_activation_is_idempotent(): void
    {
        $u = $this->user();
        $id = $this->requestTransfer($u);
        $this->assertDatabaseHas('transfer_requests', ['id' => $id, 'amount_minor' => 2900, 'status' => 'pending']);
        $this->get('/account/lessons/1')->assertForbidden();
        DB::table('subscription_plans')->where('id', 1)->update(['price_minor' => 9999, 'duration_days' => 1]);
        DB::table('plan_levels')->where('plan_id', 1)->delete();
        $admin = $this->user(true);
        $this->actingAs($admin)->get('/admin/transfers/'.$id)->assertOk();
        $this->post('/admin/transfers/'.$id, ['decision' => 'approved', 'confirmed' => 1])->assertRedirect();
        $this->post('/admin/transfers/'.$id, ['decision' => 'approved', 'confirmed' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('subscriptions')->count());
        $s = DB::table('subscriptions')->first();
        $this->assertSame([1, 2, 3], json_decode($s->level_ids, true));
        $this->assertSame(30, (int) round(Carbon::parse($s->starts_at)->diffInDays($s->ends_at)));
        $this->actingAs($u)->get('/account/levels/1')->assertOk();
        $this->get('/account/lessons/1')->assertOk();
        $this->get('/account/lessons/2/file')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/account/levels/6')->assertForbidden();
        DB::table('subscriptions')->where('id', $s->id)->update(['ends_at' => now()->subSecond()]);
        $this->get('/account/lessons/2/file')->assertForbidden();
    }

    public function test_admin_can_extend_and_cancel_and_student_cannot_manage_subscriptions(): void
    {
        $u = $this->user();
        $id = $this->requestTransfer($u);
        $admin = $this->user(true);
        $this->actingAs($admin);
        $this->post('/admin/transfers/'.$id, ['decision' => 'approved', 'confirmed' => 1]);
        $s = DB::table('subscriptions')->first();
        $this->patch('/admin/subscriptions/'.$s->id, ['action' => 'extend'])->assertRedirect();
        $this->assertSame(60, (int) round(Carbon::parse($s->starts_at)->diffInDays(DB::table('subscriptions')->value('ends_at'))));
        $this->patch('/admin/subscriptions/'.$s->id, ['action' => 'cancel'])->assertRedirect();
        $this->actingAs($u)->get('/account/levels/1')->assertForbidden();
        $this->patch('/admin/subscriptions/'.$s->id, ['action' => 'extend'])->assertForbidden();
    }

    public function test_receipt_is_private_rejection_grants_no_access_and_svg_is_rejected(): void
    {
        $u = $this->user();
        $id = $this->requestTransfer($u);
        $this->get('/account/transfer-proofs/'.$id)->assertOk();
        $this->actingAs($this->user())->get('/account/transfer-proofs/'.$id)->assertForbidden();
        $this->get('/admin/transfers')->assertForbidden();
        $this->actingAs($this->user(true))->post('/admin/transfers/'.$id, ['decision' => 'rejected', 'confirmed' => 1, 'review_note' => 'No transfer received'])->assertRedirect();
        $this->assertSame(0, DB::table('subscriptions')->count());
        $this->post('/admin/transfers/'.$id, ['decision' => 'approved', 'confirmed' => 1])->assertStatus(409);
        $this->actingAs($u)->post('/account/subscribe/1', ['method_id' => 1, 'payer_name' => 'Test', 'proof' => UploadedFile::fake()->createWithContent('proof.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'acknowledge' => 1])->assertSessionHasErrors('proof');
    }

    public function test_editing_plans_questions_lessons_methods_and_levels(): void
    {
        $this->actingAs($this->user(true));
        $t = $this->translations();
        $this->post('/admin/learning/plans', ['translations' => $t, 'price' => '45.25', 'currency' => 'USD', 'duration_days' => 90, 'level_ids' => [2, 4], 'active' => 1, 'approved' => 1])->assertRedirect('/admin/learning/plans');
        $id = DB::table('subscription_plans')->latest('id')->value('id');
        $this->assertDatabaseHas('subscription_plans', ['id' => $id, 'price_minor' => 4525]);
        $this->put('/admin/learning/plans/'.$id, ['translations' => $t, 'price' => '50.00', 'currency' => 'USD', 'duration_days' => 30, 'level_ids' => [1], 'active' => 1])->assertRedirect('/admin/learning/plans');
        $this->assertSame([1], DB::table('plan_levels')->where('plan_id', $id)->pluck('level_id')->all());
        $this->delete('/admin/learning/plans/'.$id)->assertRedirect();
        $this->post('/admin/learning/questions', ['translations' => $t, 'correct_answer' => 'B', 'points' => 5, 'skill' => 'reading', 'active' => 1])->assertRedirect('/admin/learning/questions');
        $this->post('/admin/learning/lessons', ['translations' => $t, 'level_id' => 1, 'type' => 'pdf', 'file' => UploadedFile::fake()->createWithContent('practice.pdf', file_get_contents(resource_path('demo/french-practice.pdf'))), 'sort_order' => 4, 'active' => 1])->assertRedirect('/admin/learning/lessons');
        $this->post('/admin/learning/methods', ['translations' => $t, 'active' => 1])->assertSessionHasErrors('account_details');
        $this->put('/admin/learning/levels/1', ['translations' => $t, 'min_score' => 3])->assertStatus(422);
    }

    public function test_later_stages_are_blocked_in_public_and_admin_areas(): void
    {
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '2']);
        $this->get('/subscriptions')->assertOk()->assertDontSee('account/subscribe');
        $this->actingAs($this->user())->get('/account/learning')->assertNotFound();
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '3']);
        $this->get('/account/learning')->assertOk();
        $this->get('/account/subscribe/1')->assertNotFound();
        $this->post('/account/subscribe/1')->assertNotFound();
        $this->actingAs($this->user(true))->get('/admin/features')->assertNotFound();
    }

    public function test_seeding_is_repeatable_and_keeps_owner_edits(): void
    {
        DB::table('learning_levels')->where('id', 1)->update(['min_score' => 2]);
        $this->seed();
        $this->assertSame(6, DB::table('learning_levels')->count());
        $this->assertSame(12, DB::table('placement_questions')->count());
        $this->assertDatabaseHas('learning_levels', ['id' => 1, 'min_score' => 2]);
        $this->assertSame(0, DB::table('payment_methods')->where('active', true)->count());
    }

    public function test_language_switching_does_not_consume_the_registration_limit(): void
    {
        Cache::flush();
        for ($i = 0; $i < 8; $i++) {
            $this->post('/language/es', ['return' => '/'])->assertRedirect('/');
        }
        $this->post('/register', ['name' => 'Spanish learner', 'email' => 'rate-test@example.test', 'password' => 'Student!2026', 'password_confirmation' => 'Student!2026', 'locale' => 'es', 'timezone' => 'UTC', 'consent' => 1])->assertRedirect('/account/placement');
    }

    public function test_result_details_are_private_and_retain_the_graded_answers(): void
    {
        $user = $this->user();
        $attempt = app(Learning::class)->start($user);
        $answers = [];
        foreach (json_decode($attempt->questions_snapshot) as $q) {
            $answers[$q->id] = $q->correct_answer;
        }
        app(Learning::class)->grade($user, $attempt->id, $answers);
        $this->actingAs($user)->get('/account/results/'.$attempt->id)->assertOk()->assertSee('100%');
        $this->actingAs($this->user())->get('/account/results/'.$attempt->id)->assertNotFound();
    }

    public function test_production_hides_unapproved_plans_and_deleted_plan_cannot_change_pending_access(): void
    {
        $user = $this->user();
        $id = $this->requestTransfer($user);
        $this->app->instance('env', 'production');
        $this->assertCount(0, app(Learning::class)->plans());
        DB::table('subscription_plans')->where('id', 1)->update(['approved' => true]);
        $this->assertCount(1, app(Learning::class)->plans());
        DB::table('subscription_plans')->where('id', 1)->delete();
        app(Learning::class)->review($id, $this->user(true), 'approved', null);
        $this->assertTrue(app(Learning::class)->access($user->id, 1));
        $this->assertFalse(app(Learning::class)->access($user->id, 6));
    }

    public function test_phase_one_dashboard_restricts_links_reads_and_writes_without_new_roles(): void
    {
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '1']);
        $this->actingAs($this->user(true));
        foreach (['/admin', '/admin/settings', '/admin/messages', '/admin/content/policy'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get('/admin')->assertDontSee('href="'.url('/admin/students').'"', false)->assertDontSee('href="'.url('/admin/payments').'"', false)->assertDontSee('href="'.url('/admin/stages').'"', false);
        foreach (['/admin/students', '/admin/learning/plans', '/admin/learning/questions', '/admin/transfers', '/admin/payments', '/admin/stages', '/admin/features'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/admin/learning/plans', [])->assertNotFound();
        $this->put('/admin/stages', ['stage' => 4])->assertNotFound();
        $this->get(URL::temporarySignedRoute('review', now()->addHour(), ['stage' => 4, 'version' => '1']))->assertRedirect('/');
        $this->get('/admin/payments')->assertNotFound();
    }

    public function test_phase_transitions_reveal_admin_modules_and_preserve_data(): void
    {
        $this->actingAs($this->user(true));
        $count = DB::table('subscription_plans')->count();
        $this->artisan('academy:stage', ['stage' => 2])->assertSuccessful();
        $this->get('/admin/content/course')->assertOk();
        $this->get('/admin/learning/plans')->assertOk();
        $this->get('/admin/students')->assertNotFound();
        $this->artisan('academy:stage', ['stage' => 3])->assertSuccessful();
        $this->get('/admin/students')->assertOk();
        $this->get('/admin/learning/questions')->assertOk();
        $this->get('/admin/transfers')->assertNotFound();
        $this->artisan('academy:stage', ['stage' => 4])->assertSuccessful();
        $this->get('/admin/features')->assertOk();
        $this->get('/admin/transfers')->assertOk();
        $this->assertSame($count, DB::table('subscription_plans')->count());
    }
}
