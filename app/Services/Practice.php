<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Timed self-practice tests. Multiple-choice skills are graded on the server; writing and speaking are stored for self-review against a model answer. */
class Practice
{
    public const SKILLS = ['reading' => 'book', 'listening' => 'headphones', 'writing' => 'pen', 'speaking' => 'mic'];

    public const GRADED = ['reading', 'listening'];

    /** Seconds accepted after the deadline before a submission is marked late. */
    public const GRACE = 120;

    public function __construct(private Learning $learning) {}

    public function tests()
    {
        return DB::table('practice_tests')->where('active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    public function canTake(User $user, object $test): bool
    {
        return $user->isAdmin() || ! $test->level_id || $this->learning->access($user->id, (int) $test->level_id);
    }

    public function questions(int $testId)
    {
        return DB::table('practice_questions')->where('test_id', $testId)->where('active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** Resume the running attempt for this test, or start a new one with a server-side deadline. */
    public function start(User $user, object $test): object
    {
        $running = DB::table('practice_attempts')->where('user_id', $user->id)->where('test_id', $test->id)->whereNull('completed_at')->where('deadline_at', '>', now()->subSeconds(self::GRACE))->latest('id')->first();
        if ($running) {
            return $running;
        }
        $questions = in_array($test->skill, self::GRADED, true) ? $this->questions($test->id) : collect();
        abort_if(in_array($test->skill, self::GRADED, true) && $questions->isEmpty(), 404);
        $id = DB::table('practice_attempts')->insertGetId(['user_id' => $user->id, 'test_id' => $test->id, 'snapshot' => json_encode(['test' => $test, 'questions' => $questions], JSON_UNESCAPED_UNICODE), 'deadline_at' => now()->addMinutes($test->duration_minutes), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('practice_attempts')->find($id);
    }

    public function submit(User $user, int $id, array $answers, ?string $text, ?UploadedFile $recording): object
    {
        $path = $recording?->store('practice-recordings', 'local');
        try {
            return DB::transaction(function () use ($user, $id, $answers, $text, $recording, $path) {
                $attempt = DB::table('practice_attempts')->where('id', $id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                if ($attempt->completed_at) {
                    if ($path) {
                        Storage::disk('local')->delete($path);
                    }

                    return $attempt;
                }
                $snapshot = json_decode($attempt->snapshot, true);
                $data = ['completed_at' => now(), 'updated_at' => now()];
                if (in_array($snapshot['test']['skill'], self::GRADED, true)) {
                    $score = $possible = 0;
                    $stored = [];
                    foreach ($snapshot['questions'] as $question) {
                        $answer = $answers[$question['id']] ?? null;
                        $stored[$question['id']] = in_array($answer, ['A', 'B', 'C', 'D'], true) ? $answer : null; // unanswered counts as wrong
                        $possible += $question['points'];
                        if ($stored[$question['id']] === $question['correct_answer']) {
                            $score += $question['points'];
                        }
                    }
                    $data += ['answers' => json_encode($stored), 'score' => $score, 'possible' => $possible, 'percentage' => (int) floor(100 * $score / max(1, $possible))];
                } elseif ($snapshot['test']['skill'] === 'writing') {
                    $data['text_answer'] = trim((string) $text);
                } elseif ($path) {
                    $data += ['recording_path' => $path, 'recording_mime' => $recording->getMimeType()];
                }
                DB::table('practice_attempts')->where('id', $id)->update($data);
                if ($path && ! isset($data['recording_path'])) {
                    Storage::disk('local')->delete($path);
                }

                return DB::table('practice_attempts')->find($id);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function isLate(object $attempt): bool
    {
        return $attempt->completed_at && strtotime($attempt->completed_at) > strtotime($attempt->deadline_at) + self::GRACE;
    }

    public static function words(?string $text): int
    {
        return preg_match_all('/[\p{L}\p{N}’\'-]+/u', (string) $text);
    }
}
