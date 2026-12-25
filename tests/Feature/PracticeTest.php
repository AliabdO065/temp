<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->withSession(['locale' => 'en']);
    }

    private function user(bool $admin = false): User
    {
        $user = User::create(['name' => 'Practice test', 'email' => uniqid().'@example.test', 'password' => 'Testing!2026', 'locale' => 'en', 'timezone' => 'UTC']);
        $user->forceFill(['role' => $admin ? 'admin' : 'student', 'email_verified_at' => now()])->save();

        return $user;
    }

    private function test(string $skill): object
    {
        return DB::table('practice_tests')->where('skill', $skill)->first();
    }

    private function start(User $user, string $skill): int
    {
        $this->actingAs($user)->post('/account/practice/'.$this->test($skill)->id)->assertRedirect();

        return (int) DB::table('practice_attempts')->where('user_id', $user->id)->latest('id')->value('id');
    }

    public function test_reading_is_timed_and_graded_on_the_server_from_the_snapshot(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/account/practice')->assertOk()->assertSee('Reading · short text (sample)')->assertDontSee('>learning.', false);
        $id = $this->start($user, 'reading');
        $this->get('/account/practice/attempts/'.$id)->assertOk()->assertSee('data-deadline', false)->assertDontSee('correct_answer');
        $this->assertSame($id, $this->start($user, 'reading'), 'a running attempt is resumed');

        $questions = DB::table('practice_questions')->where('test_id', $this->test('reading')->id)->orderBy('sort_order')->get();
        DB::table('practice_questions')->update(['correct_answer' => 'A']); // later edits must not change a running attempt
        $answers = [$questions[0]->id => 'C', $questions[1]->id => 'A']; // one right, one wrong, one unanswered
        $this->post('/account/practice/attempts/'.$id, ['answers' => $answers])->assertRedirect('/account/practice/attempts/'.$id);

        $attempt = DB::table('practice_attempts')->find($id);
        $this->assertSame([1, 3, 33], [(int) $attempt->score, (int) $attempt->possible, (int) $attempt->percentage]);
        $this->assertNotNull($attempt->completed_at);
        $this->post('/account/practice/attempts/'.$id, ['answers' => array_fill_keys($questions->pluck('id')->all(), 'C')]);
        $this->assertSame(1, (int) DB::table('practice_attempts')->find($id)->score, 'a completed attempt is never regraded');
        $this->get('/account/practice/attempts/'.$id)->assertOk()->assertSee('33%')->assertSee('No answer');
    }

    public function test_attempts_are_private_and_level_tests_need_access(): void
    {
        $owner = $this->user();
        $id = $this->start($owner, 'reading');
        $other = $this->user();
        $this->actingAs($other)->get('/account/practice/attempts/'.$id)->assertNotFound();
        $this->post('/account/practice/attempts/'.$id, ['answers' => []])->assertNotFound();
        $this->post('/account/practice/'.$this->test('speaking')->id)->assertForbidden(); // level 2 without subscription
        $this->post('/account/practice/'.$this->test('listening')->id)->assertNotFound(); // inactive
        $this->get('/account/practice/'.$this->test('speaking')->id.'/audio')->assertForbidden();
    }

    public function test_writing_and_speaking_are_saved_for_self_review_with_a_model_answer(): void
    {
        $user = $this->user();
        $id = $this->start($user, 'writing');
        $this->post('/account/practice/attempts/'.$id, ['text_answer' => 'Bonjour Karim, je suis bien arrivé.'])->assertRedirect();
        $this->get('/account/practice/attempts/'.$id)->assertOk()->assertSee('Bonjour Karim, je suis bien arrivé.')->assertSee('6 words')->assertSee('Model answer')->assertSee('Me voici enfin à Montréal');

        DB::table('practice_tests')->where('skill', 'speaking')->update(['level_id' => null]);
        $id = $this->start($user, 'speaking');
        $this->post('/account/practice/attempts/'.$id, ['recording' => UploadedFile::fake()->create('speaking.webm', 50, 'audio/webm')])->assertRedirect();
        $attempt = DB::table('practice_attempts')->find($id);
        Storage::disk('local')->assertExists($attempt->recording_path);
        $this->get('/account/practice/attempts/'.$id.'/recording')->assertOk();
        $this->actingAs($this->user())->get('/account/practice/attempts/'.$id.'/recording')->assertForbidden();
        $this->actingAs($this->user(true))->get('/account/practice/attempts/'.$id.'/recording')->assertOk();
    }

    public function test_recording_type_is_validated(): void
    {
        DB::table('practice_tests')->where('skill', 'speaking')->update(['level_id' => null]);
        $user = $this->user();
        $id = $this->start($user, 'speaking');
        $this->post('/account/practice/attempts/'.$id, ['recording' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHasErrors('recording');
        $this->assertNull(DB::table('practice_attempts')->find($id)->completed_at);
    }

    public function test_admin_manages_tests_questions_and_private_listening_audio(): void
    {
        $admin = $this->user(true);
        $t = array_fill_keys(['ar', 'en', 'fr', 'es'], ['title' => 'Listening A2', 'body' => 'Listen', 'answer' => '']);
        $this->actingAs($admin)->get('/admin/learning/practice')->assertOk()->assertSee('استماع');
        $this->get('/admin/learning/practice/create')->assertOk();
        $this->post('/admin/learning/practice', ['translations' => $t, 'skill' => 'listening', 'duration_minutes' => 15, 'sort_order' => 5, 'active' => 1])->assertSessionHasErrors('audio');
        $this->post('/admin/learning/practice', ['translations' => $t, 'skill' => 'listening', 'duration_minutes' => 15, 'sort_order' => 5, 'active' => 1, 'audio' => UploadedFile::fake()->create('a.mp3', 100, 'audio/mpeg')])->assertRedirect('/admin/learning/practice');
        $test = DB::table('practice_tests')->latest('id')->first();
        Storage::disk('local')->assertExists($test->audio_path);

        $q = array_fill_keys(['ar', 'en', 'fr', 'es'], ['title' => 'Où est-il ?', 'A' => 'ici', 'B' => 'là', 'C' => 'loin', 'D' => 'près']);
        $this->get('/admin/learning/practice-questions/create?test='.$test->id)->assertOk();
        $this->post('/admin/learning/practice-questions', ['translations' => $q, 'test_id' => $test->id, 'correct_answer' => 'B', 'points' => 2, 'sort_order' => 0, 'active' => 1])->assertRedirect('/admin/learning/practice-questions');

        $student = $this->user();
        $this->actingAs($student)->get('/account/practice/'.$test->id.'/audio')->assertOk();
        $this->post('/account/practice/'.$test->id)->assertRedirect();

        $this->actingAs($admin)->delete('/admin/learning/practice/'.$test->id)->assertRedirect();
        Storage::disk('local')->assertMissing($test->audio_path);
        $attempt = DB::table('practice_attempts')->where('user_id', $student->id)->latest('id')->first();
        $this->assertNull($attempt->test_id, 'attempts survive deletion through their snapshot');
        $this->actingAs($student)->get('/account/practice/attempts/'.$attempt->id)->assertOk();
    }

    public function test_practice_follows_the_delivery_stage(): void
    {
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '2']);
        $this->actingAs($this->user())->get('/account/practice')->assertNotFound();
        $this->actingAs($this->user(true))->get('/admin/learning/practice')->assertNotFound();
        $this->get('/')->assertDontSee('/account/practice', false);
        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '3']);
        app(\App\Services\Site::class)->refresh();
        $this->get('/admin/learning/practice')->assertOk();
        $this->get('/')->assertSee('/account/practice', false);
    }

    public function test_demo_content_command_fills_only_empty_places_and_keeps_existing_rows(): void
    {
        DB::table('practice_tests')->delete();
        DB::table('placement_questions')->update(['active' => false]);
        $lesson = DB::table('learning_lessons')->orderBy('id')->first();
        DB::table('learning_lessons')->where('id', $lesson->id)->update(['active' => false]);
        DB::table('learning_lessons')->where('id', '<>', $lesson->id)->delete();
        $plans = DB::table('subscription_plans')->get();

        $this->artisan('academy:demo-content', ['--force' => true])->assertSuccessful();

        $this->assertSame(4, DB::table('practice_tests')->count());
        $this->assertSame(12, DB::table('learning_lessons')->count());
        $this->assertFalse((bool) DB::table('learning_lessons')->where('id', $lesson->id)->value('active'));
        $this->assertSame(12, DB::table('placement_questions')->where('active', true)->count());
        $this->assertEquals($plans, DB::table('subscription_plans')->get());

        $this->artisan('academy:demo-content', ['--force' => true])->assertSuccessful();
        $this->assertSame(4, DB::table('practice_tests')->count());
    }
}
