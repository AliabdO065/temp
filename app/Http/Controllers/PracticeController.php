<?php

namespace App\Http\Controllers;

use App\Services\Learning;
use App\Services\Practice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PracticeController
{
    public function __construct(private Practice $practice, private Learning $learning) {}

    public function index(Request $r)
    {
        return view('practice.index', ['tests' => $this->practice->tests()->groupBy('skill'), 'attempts' => DB::table('practice_attempts')->where('user_id', $r->user()->id)->whereNotNull('completed_at')->latest('id')->limit(20)->get(), 'practice' => $this->practice, 'learning' => $this->learning]);
    }

    public function start(Request $r, int $id)
    {
        $test = DB::table('practice_tests')->where('id', $id)->where('active', true)->firstOrFail();
        abort_unless($this->practice->canTake($r->user(), $test), 403, __('learning.access_required'));

        return redirect('/account/practice/attempts/'.$this->practice->start($r->user(), $test, (string) $r->input('mode', 'exam'))->id);
    }

    public function show(Request $r, int $id)
    {
        $attempt = DB::table('practice_attempts')->where('id', $id)->where('user_id', $r->user()->id)->firstOrFail();
        $snapshot = json_decode($attempt->snapshot, true);

        return view($attempt->completed_at ? 'practice.result' : 'practice.take', ['attempt' => $attempt, 'test' => (object) $snapshot['test'], 'questions' => $snapshot['questions'], 'practice' => $this->practice, 'learning' => $this->learning]);
    }

    public function submit(Request $r, int $id)
    {
        $data = $r->validate(['answers' => 'nullable|array|max:100', 'answers.*' => 'nullable|in:A,B,C,D', 'text_answer' => 'nullable|string|max:20000', 'recording' => 'nullable|file|max:20480|mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/mpeg,audio/wav,audio/x-wav']);
        $this->practice->submit($r->user(), $id, $data['answers'] ?? [], $data['text_answer'] ?? null, $r->file('recording'));

        return redirect('/account/practice/attempts/'.$id)->with('success', __('learning.practice_saved'));
    }

    /** Listening audio: private file, only for students allowed to take the test. */
    public function audio(Request $r, int $id)
    {
        $test = DB::table('practice_tests')->where('id', $id)->firstOrFail();
        abort_unless(($test->active || $r->user()->isAdmin()) && $this->practice->canTake($r->user(), $test), 403);
        abort_unless($test->audio_path && Storage::disk('local')->exists($test->audio_path), 404);

        return response()->file(Storage::disk('local')->path($test->audio_path), ['Content-Type' => $test->audio_mime ?: 'audio/mpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Picture or recording attached to one question: private, for students allowed to take its test. */
    public function questionMedia(Request $r, int $id, string $type)
    {
        $question = DB::table('practice_questions')->where('id', $id)->firstOrFail();
        $test = DB::table('practice_tests')->where('id', $question->test_id)->firstOrFail();
        abort_unless((($test->active && $question->active) || $r->user()->isAdmin()) && $this->practice->canTake($r->user(), $test), 403);
        $path = $type === 'image' ? $question->image_path : $question->audio_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $mime = ($type === 'image' ? $question->image_mime : $question->audio_mime) ?: ($type === 'image' ? 'image/jpeg' : 'audio/mpeg');

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Public monthly writing/speaking subjects with the official task format. Model answers stay for students with access. */
    public function topics(Request $r, string $skill = 'writing')
    {
        abort_unless(in_array($skill, ['writing', 'speaking'], true), 404);

        return view('practice.topics', ['skill' => $skill, 'months' => $this->practice->topics($skill), 'practice' => $this->practice, 'learning' => $this->learning]);
    }

    /** A student's own speaking recording; administrators may listen to review it. */
    public function recording(Request $r, int $id)
    {
        $attempt = DB::table('practice_attempts')->where('id', $id)->firstOrFail();
        abort_unless($r->user()->isAdmin() || $attempt->user_id === $r->user()->id, 403);
        abort_unless($attempt->recording_path && Storage::disk('local')->exists($attempt->recording_path), 404);

        return response()->file(Storage::disk('local')->path($attempt->recording_path), ['Content-Type' => $attempt->recording_mime ?: 'audio/webm', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
