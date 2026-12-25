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

    public function test_training_mode_checks_answers_at_once_and_exam_mode_hides_them(): void
    {
        $user = $this->user();
        $test = $this->test('reading');
        $this->actingAs($user)->post('/account/practice/'.$test->id, ['mode' => 'training'])->assertRedirect();
        $training = DB::table('practice_attempts')->where('user_id', $user->id)->latest('id')->first();
        $this->assertSame('training', $training->mode);
        $this->get('/account/practice/attempts/'.$training->id)->assertOk()->assertSee('data-correct=', false)->assertSee('data-mode="training"', false)->assertDontSee('data-timer', false);

        $this->post('/account/practice/'.$test->id, ['mode' => 'exam'])->assertRedirect();
        $exam = DB::table('practice_attempts')->where('user_id', $user->id)->latest('id')->first();
        $this->assertNotSame($training->id, $exam->id, 'modes keep separate attempts');
        $this->assertSame('exam', $exam->mode);
        $this->get('/account/practice/attempts/'.$exam->id)->assertOk()->assertDontSee('data-correct=', false)->assertSee('data-timer', false);

        DB::table('practice_tests')->where('skill', 'writing')->update(['level_id' => null]);
        $this->post('/account/practice/'.$this->test('writing')->id, ['mode' => 'training'])->assertRedirect();
        $this->assertSame('exam', DB::table('practice_attempts')->where('user_id', $user->id)->latest('id')->value('mode'), 'writing has no training mode');
    }

    public function test_result_shows_an_estimated_score_and_explanations(): void
    {
        $this->assertSame(['score' => 100, 'level' => 'A1'], \App\Services\Practice::estimate(0));
        $this->assertSame(['score' => 400, 'level' => 'B2'], \App\Services\Practice::estimate(50));
        $this->assertSame(['score' => 699, 'level' => 'C2'], \App\Services\Practice::estimate(100));

        $question = DB::table('practice_questions')->where('test_id', $this->test('reading')->id)->orderBy('sort_order')->first();
        $tr = json_decode($question->translations, true);
        $tr['en']['explanation'] = 'Deux ans is stated in the first sentence.';
        DB::table('practice_questions')->where('id', $question->id)->update(['translations' => json_encode($tr)]);

        $user = $this->user();
        $id = $this->start($user, 'reading');
        $this->post('/account/practice/attempts/'.$id, ['answers' => [$question->id => 'C']]);
        $this->get('/account/practice/attempts/'.$id)->assertOk()->assertSee('/ 699')->assertSee('A2')->assertSee('Deux ans is stated in the first sentence.');
    }

    public function test_questions_carry_a_private_document_picture_and_audio(): void
    {
        $admin = $this->user(true);
        $reading = $this->test('reading');
        $q = array_fill_keys(['ar', 'en', 'fr', 'es'], ['title' => 'Que propose cette annonce ?', 'body' => 'À louer : studio meublé près du métro.', 'explanation' => 'Le mot « louer ».', 'A' => 'Une vente', 'B' => 'Une location', 'C' => 'Un emploi', 'D' => 'Un cours']);
        $this->actingAs($admin)->post('/admin/learning/practice-questions', ['translations' => $q, 'test_id' => $reading->id, 'correct_answer' => 'B', 'points' => 3, 'sort_order' => 9, 'active' => 1, 'image' => UploadedFile::fake()->image('annonce.png', 400, 300), 'audio' => UploadedFile::fake()->create('q.mp3', 50, 'audio/mpeg')])->assertRedirect('/admin/learning/practice-questions');
        $question = DB::table('practice_questions')->latest('id')->first();
        Storage::disk('local')->assertExists([$question->image_path, $question->audio_path]);

        $student = $this->user();
        $id = $this->start($student, 'reading');
        $this->get('/account/practice/attempts/'.$id)->assertOk()->assertSee('À louer : studio meublé près du métro.')->assertSee('/account/practice/questions/'.$question->id.'/image', false)->assertSee('/account/practice/questions/'.$question->id.'/audio', false);
        $this->get('/account/practice/questions/'.$question->id.'/image')->assertOk();
        $this->get('/account/practice/questions/'.$question->id.'/audio')->assertOk();

        DB::table('practice_tests')->where('id', $reading->id)->update(['level_id' => 2]);
        $this->actingAs($this->user())->get('/account/practice/questions/'.$question->id.'/image')->assertForbidden();

        $old = $question->image_path;
        $this->actingAs($admin)->put('/admin/learning/practice-questions/'.$question->id, ['translations' => $q, 'test_id' => $reading->id, 'correct_answer' => 'B', 'points' => 3, 'sort_order' => 9, 'active' => 1, 'remove_image' => 1])->assertRedirect();
        Storage::disk('local')->assertMissing($old);
        $this->assertNull(DB::table('practice_questions')->find($question->id)->image_path);
        $this->delete('/admin/learning/practice/'.$reading->id)->assertRedirect();
        Storage::disk('local')->assertMissing($question->audio_path);
    }

    public function test_listening_can_be_activated_with_audio_on_its_questions(): void
    {
        $admin = $this->user(true);
        $listening = $this->test('listening');
        $question = DB::table('practice_questions')->where('test_id', $listening->id)->first();
        DB::table('practice_questions')->where('id', $question->id)->update(['audio_path' => 'practice-questions/x.mp3', 'audio_mime' => 'audio/mpeg']);
        $t = json_decode($listening->translations, true);
        $this->actingAs($admin)->put('/admin/learning/practice/'.$listening->id, ['translations' => $t, 'skill' => 'listening', 'duration_minutes' => 10, 'sort_order' => 1, 'active' => 1, 'topic_month' => '2026-11'])->assertRedirect('/admin/learning/practice');
        $saved = DB::table('practice_tests')->find($listening->id);
        $this->assertTrue((bool) $saved->active);
        $this->assertStringStartsWith('2026-11-01', (string) $saved->topic_month);
    }

    public function test_public_topics_list_subjects_by_month_and_keep_model_answers_for_students(): void
    {
        $writing = $this->test('writing');
        DB::table('practice_tests')->where('id', $writing->id)->update(['topic_month' => '2026-11-01']);
        $this->get('/topics/writing')->assertOk()->assertSee('Written expression topics')->assertSee('Writing · message to a friend (sample)')->assertSee('November 2026')->assertSee('Task 3')->assertDontSee('Me voici enfin à Montréal')->assertSee('/register', false);
        $this->get('/topics/speaking')->assertOk()->assertSee('Speaking · introduce yourself (sample)');
        $this->get('/topics')->assertOk()->assertSee('Written expression topics');
        $this->get('/topics/reading')->assertNotFound();

        $this->actingAs($this->user())->get('/topics/writing')->assertOk()->assertSee('Me voici enfin à Montréal')->assertSee('/account/practice/'.$writing->id, false);
        $this->get('/sitemap.xml')->assertSee('topics/writing');

        DB::table('site_settings')->where('key', 'public_stage')->update(['value' => '2']);
        app(\App\Services\Site::class)->refresh();
        $this->get('/topics/writing')->assertNotFound();
    }
}
