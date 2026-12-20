<?php

namespace App\Http\Controllers;

use App\Services\Learning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LearningController
{
    public function __construct(private Learning $learning) {}

    public function path()
    {
        return view('learning.path', ['levels' => DB::table('learning_levels')->orderBy('position')->get(), 'attempt' => DB::table('placement_attempts')->where('user_id', auth()->id())->whereNotNull('completed_at')->latest('id')->first(), 'subscriptions' => $this->learning->subscriptions(auth()->id()), 'learning' => $this->learning]);
    }

    public function placement()
    {
        return view('learning.placement', ['attempt' => $this->learning->start(auth()->user()), 'learning' => $this->learning]);
    }

    public function grade(Request $r)
    {
        $data = $r->validate(['attempt_id' => 'required|integer', 'answers' => 'required|array|max:50', 'answers.*' => 'required|in:A,B,C,D']);
        $this->learning->grade($r->user(), $data['attempt_id'], $data['answers']);

        return redirect('/account/learning')->with('success', __('learning.placement_saved'));
    }

    public function result(int $id)
    {
        $attempt = DB::table('placement_attempts')->where('id', $id)->where('user_id', auth()->id())->whereNotNull('completed_at')->firstOrFail();

        return view('learning.result', compact('attempt'));
    }

    public function level(int $id)
    {
        $level = DB::table('learning_levels')->find($id);
        abort_unless($level, 404);
        abort_unless($this->learning->access(auth()->id(), $id), 403, __('learning.access_required'));

        return view('learning.level', ['level' => $level, 'lessons' => DB::table('learning_lessons')->where('level_id', $id)->where('active', true)->orderBy('sort_order')->get(), 'learning' => $this->learning]);
    }

    public function lesson(int $id)
    {
        $lesson = DB::table('learning_lessons')->where('id', $id)->where('active', true)->firstOrFail();
        abort_unless($this->learning->access(auth()->id(), $lesson->level_id), 403);

        return view('learning.lesson', compact('lesson') + ['learning' => $this->learning]);
    }

    public function file(Request $r, int $id)
    {
        $lesson = DB::table('learning_lessons')->where('id', $id)->where('active', true)->where('type', 'pdf')->firstOrFail();
        abort_unless($this->learning->access(auth()->id(), $lesson->level_id), 403);
        abort_unless($lesson->path && Storage::disk('local')->exists($lesson->path), 404);
        $path = Storage::disk('local')->path($lesson->path);
        $headers = ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $r->boolean('download') ? response()->download($path, 'lesson-'.$id.'.pdf', $headers) : response()->file($path, $headers);
    }

    public function plans()
    {
        return view('learning.plans', ['plans' => $this->learning->plans(), 'levels' => DB::table('learning_levels')->orderBy('position')->get(), 'learning' => $this->learning]);
    }

    public function subscribe(int $id)
    {
        $plan = $this->learning->plans()->firstWhere('id', $id);
        abort_unless($plan, 404);

        return view('learning.subscribe', compact('plan') + ['methods' => DB::table('payment_methods')->where('active', true)->get(), 'learning' => $this->learning]);
    }

    public function transfer(Request $r, int $id)
    {
        $plan = $this->learning->plans()->firstWhere('id', $id);
        abort_unless($plan, 404);
        $data = $r->validate(['method_id' => 'required|integer', 'payer_name' => 'required|string|max:150', 'transaction_reference' => 'nullable|string|max:150', 'notes' => 'nullable|string|max:1000', 'proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120', 'acknowledge' => 'accepted']);
        $method = DB::table('payment_methods')->where('id', $data['method_id'])->where('active', true)->firstOrFail();
        $levels = DB::table('plan_levels')->where('plan_id', $id)->pluck('level_id')->map(fn ($id) => (int) $id)->all();
        abort_unless(count($levels), 422);
        $path = $r->file('proof')->store('transfer-proofs', 'local');
        try {
            DB::table('transfer_requests')->insert(['reference' => (string) Str::uuid(), 'user_id' => auth()->id(), 'plan_id' => $id, 'method_id' => $method->id, 'snapshot' => json_encode(['translations' => json_decode($plan->translations, true), 'duration_days' => $plan->duration_days, 'level_ids' => $levels, 'method' => json_decode($method->translations, true), 'account_details' => $method->account_details], JSON_UNESCAPED_UNICODE), 'amount_minor' => $plan->price_minor, 'currency' => $plan->currency, 'payer_name' => $data['payer_name'], 'transaction_reference' => $data['transaction_reference'] ?? null, 'notes' => $data['notes'] ?? null, 'proof_path' => $path, 'proof_mime' => $r->file('proof')->getMimeType(), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return redirect('/account/subscriptions')->with('success', __('learning.transfer_saved'));
    }

    public function subscriptions()
    {
        return view('learning.subscriptions', ['subscriptions' => $this->learning->subscriptions(auth()->id()), 'requests' => DB::table('transfer_requests')->where('user_id', auth()->id())->latest('id')->get(), 'learning' => $this->learning]);
    }

    public function proof(int $id)
    {
        $request = DB::table('transfer_requests')->where('id', $id)->firstOrFail();
        abort_unless(auth()->user()->isAdmin() || $request->user_id === auth()->id(), 403);
        abort_unless(Storage::disk('local')->exists($request->proof_path), 404);

        return response()->file(Storage::disk('local')->path($request->proof_path), ['Content-Type' => $request->proof_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
