<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Learning
{
    public function translated(object $row, string $field = 'title'): string
    {
        $translations = json_decode($row->translations, true);

        return $translations[app()->getLocale()][$field] ?? $translations['fr'][$field] ?? $translations['en'][$field] ?? '';
    }

    public function plans()
    {
        return DB::table('subscription_plans')->where('active', true)->when(app()->environment('production'), fn ($q) => $q->where('approved', true))->orderBy('price_minor')->get();
    }

    public function subscriptions(int $userId)
    {
        return DB::table('subscriptions')->where('user_id', $userId)->latest('id')->get();
    }

    public function access(int $userId, int $levelId): bool
    {
        if (! User::whereKey($userId)->where('active', true)->exists()) {
            return false;
        }

        return DB::table('subscriptions')->where('user_id', $userId)->where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>', now())->get()->contains(fn ($s) => in_array($levelId, json_decode($s->level_ids, true), true));
    }

    public function start(User $user): ?object
    {
        $existing = DB::table('placement_attempts')->where('user_id', $user->id)->whereNull('completed_at')->latest('id')->first();
        if ($existing) {
            return $existing;
        }
        $questions = DB::table('placement_questions')->where('active', true)->orderBy('id')->limit(50)->get();
        if ($questions->isEmpty()) {
            return null;
        }
        $id = DB::table('placement_attempts')->insertGetId(['user_id' => $user->id, 'questions_snapshot' => $questions->toJson(), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('placement_attempts')->find($id);
    }

    public function grade(User $user, int $id, array $answers): object
    {
        return DB::transaction(function () use ($user, $id, $answers) {
            $attempt = DB::table('placement_attempts')->where('id', $id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($attempt->completed_at) {
                return $attempt;
            }
            $questions = json_decode($attempt->questions_snapshot, true);
            $score = 0;
            $possible = 0;
            $stored = [];
            foreach ($questions as $question) {
                $answer = $answers[$question['id']] ?? null;
                if (! in_array($answer, ['A', 'B', 'C', 'D'], true)) {
                    throw ValidationException::withMessages(['answers' => __('learning.answer_all')]);
                }
                $stored[$question['id']] = $answer;
                $possible += $question['points'];
                if ($answer === $question['correct_answer']) {
                    $score += $question['points'];
                }
            }
            $percentage = (int) floor(100 * $score / max(1, $possible));
            $level = DB::table('learning_levels')->where('min_score', '<=', $percentage)->orderByDesc('min_score')->orderByDesc('position')->firstOrFail();
            DB::table('placement_attempts')->where('id', $id)->update(['answers' => json_encode($stored), 'score' => $score, 'possible' => $possible, 'percentage' => $percentage, 'level_id' => $level->id, 'completed_at' => now(), 'updated_at' => now()]);

            return DB::table('placement_attempts')->find($id);
        });
    }

    public function review(int $id, User $admin, string $decision, ?string $note): void
    {
        abort_unless($admin->isAdmin(), 403);
        DB::transaction(function () use ($id, $admin, $decision, $note) {
            $request = DB::table('transfer_requests')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($request->status === $decision) {
                return;
            }
            abort_unless($request->status === 'pending', 409);
            if ($decision === 'approved') {
                abort_unless(User::whereKey($request->user_id)->where('active', true)->exists(), 422);
                $snapshot = json_decode($request->snapshot, true);
                DB::table('subscriptions')->insert(['user_id' => $request->user_id, 'request_id' => $id, 'level_ids' => json_encode($snapshot['level_ids']), 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays($snapshot['duration_days']), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('transfer_requests')->where('id', $id)->update(['status' => $decision, 'review_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            $this->audit('transfer.'.$decision, (string) $id);
        });
    }

    public function manageSubscription(int $id, string $action): void
    {
        DB::transaction(function () use ($id, $action) {
            $s = DB::table('subscriptions')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($action === 'cancel') {
                $data = ['status' => 'cancelled'];
            } else {
                abort_unless($s->status === 'active', 422);
                $end = Carbon::parse($s->ends_at)->isFuture() ? Carbon::parse($s->ends_at) : now();
                $data = ['ends_at' => $end->addDays(30)];
            }
            DB::table('subscriptions')->where('id', $id)->update($data + ['updated_at' => now()]);
            $this->audit('subscription.'.$action, (string) $id);
        });
    }

    public function audit(string $action, ?string $entity = null): void
    {
        DB::table('audit_events')->insert(['user_id' => auth()->id(), 'action' => $action, 'entity' => $entity, 'created_at' => now(), 'updated_at' => now()]);
    }
}
