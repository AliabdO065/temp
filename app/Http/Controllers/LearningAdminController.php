<?php

namespace App\Http\Controllers;

use App\Services\Learning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LearningAdminController
{
    private const TABLES = ['levels' => 'learning_levels', 'lessons' => 'learning_lessons', 'plans' => 'subscription_plans', 'questions' => 'placement_questions', 'methods' => 'payment_methods', 'practice' => 'practice_tests', 'practice-questions' => 'practice_questions'];

    public function __construct(private Learning $learning) {}

    public function index(string $kind)
    {
        abort_unless(isset(self::TABLES[$kind]), 404);

        return view('learning.admin.index', ['kind' => $kind, 'items' => DB::table(self::TABLES[$kind])->orderBy('id')->paginate(25), 'learning' => $this->learning]);
    }

    public function form(string $kind, ?int $id = null)
    {
        abort_unless(isset(self::TABLES[$kind]), 404);
        abort_if($kind === 'levels' && ! $id, 404);
        $item = $id ? DB::table(self::TABLES[$kind])->find($id) : null;
        abort_if($id && ! $item, 404);

        return view('learning.admin.form', compact('kind', 'item') + ['levels' => DB::table('learning_levels')->orderBy('position')->get(), 'selected' => $kind === 'plans' && $id ? DB::table('plan_levels')->where('plan_id', $id)->pluck('level_id')->all() : [], 'tests' => $kind === 'practice-questions' ? DB::table('practice_tests')->orderBy('sort_order')->orderBy('id')->get() : collect(), 'learning' => $this->learning]);
    }

    public function save(Request $r, string $kind, ?int $id = null)
    {
        abort_unless(isset(self::TABLES[$kind]), 404);
        abort_if($kind === 'levels' && ! $id, 404);
        $item = $id ? DB::table(self::TABLES[$kind])->find($id) : null;
        abort_if($id && ! $item, 404);
        $rules = [];
        foreach (['ar', 'en', 'fr', 'es'] as $locale) {
            $rules['translations.'.$locale.'.title'] = 'required|string|max:250';
            $rules['translations.'.$locale.'.body'] = 'nullable|string|max:30000';
            if ($kind === 'practice') {
                $rules['translations.'.$locale.'.answer'] = 'nullable|string|max:30000';
            }
            if ($kind === 'practice-questions') {
                $rules['translations.'.$locale.'.explanation'] = 'nullable|string|max:5000';
            }
            if (in_array($kind, ['questions', 'practice-questions'], true)) {
                foreach (['A', 'B', 'C', 'D'] as $option) {
                    $rules['translations.'.$locale.'.'.$option] = 'required|string|max:500';
                }
            }
        }
        $rules += match ($kind) {
            'levels' => ['min_score' => 'required|integer|between:0,100'],
            'lessons' => ['level_id' => 'required|exists:learning_levels,id', 'type' => 'required|in:text,pdf', 'file' => ($r->input('type') === 'pdf' && (! $item || ! $item->path) ? 'required' : 'nullable').'|file|mimes:pdf|max:20480', 'sort_order' => 'required|integer|between:0,9999', 'active' => 'sometimes|boolean'],
            'plans' => ['price' => 'required|numeric|between:0.01,99999.99|regex:/^\d+(\.\d{1,2})?$/', 'currency' => 'required|in:USD,CAD,EUR,EGP', 'duration_days' => 'required|integer|between:1,730', 'level_ids' => 'required|array|min:1|max:6', 'level_ids.*' => 'required|integer|distinct|exists:learning_levels,id', 'active' => 'sometimes|boolean', 'approved' => 'sometimes|boolean'],
            'questions' => ['correct_answer' => 'required|in:A,B,C,D', 'points' => 'required|integer|between:1,100', 'skill' => 'required|in:grammar,reading,listening,writing,speaking', 'active' => 'sometimes|boolean'],
            'methods' => ['account_details' => 'nullable|string|max:3000', 'active' => 'sometimes|boolean'],
            'practice' => ['skill' => 'required|in:reading,listening,writing,speaking', 'level_id' => 'nullable|integer|exists:learning_levels,id', 'duration_minutes' => 'required|integer|between:1,180', 'audio' => 'nullable|file|max:30720|mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/ogg,audio/wav,audio/x-wav,audio/webm,video/mp4,video/webm', 'sort_order' => 'required|integer|between:0,9999', 'topic_month' => 'nullable|date_format:Y-m', 'active' => 'sometimes|boolean'],
            'practice-questions' => ['test_id' => 'required|integer|exists:practice_tests,id', 'correct_answer' => 'required|in:A,B,C,D', 'points' => 'required|integer|between:1,100', 'sort_order' => 'required|integer|between:0,9999', 'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096', 'audio' => 'nullable|file|max:30720|mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/ogg,audio/wav,audio/x-wav,audio/webm,video/mp4,video/webm', 'remove_image' => 'sometimes|boolean', 'remove_audio' => 'sometimes|boolean', 'active' => 'sometimes|boolean'],
        };
        $data = $r->validate($rules);
        $data['translations'] = json_encode($data['translations'], JSON_UNESCAPED_UNICODE);
        if ($kind === 'levels') {
            abort_if($item->position === 1 && (int) $data['min_score'] !== 0, 422);
            abort_if(DB::table('learning_levels')->where('id', '!=', $id)->where(fn ($q) => $q->where(fn ($q) => $q->where('position', '<', $item->position)->where('min_score', '>=', $data['min_score']))->orWhere(fn ($q) => $q->where('position', '>', $item->position)->where('min_score', '<=', $data['min_score'])))->exists(), 422);
        }
        if ($kind !== 'levels') {
            $data['active'] = $r->boolean('active');
        }
        if ($kind === 'practice') {
            $data['topic_month'] = ! empty($data['topic_month']) ? $data['topic_month'].'-01' : null;
        }
        $questionAudio = $id && DB::table('practice_questions')->where('test_id', $id)->whereNotNull('audio_path')->exists();
        if ($kind === 'practice' && $data['skill'] === 'listening' && $data['active'] && ! $r->hasFile('audio') && ! ($item->audio_path ?? null) && ! $questionAudio) {
            return back()->withInput()->withErrors(['audio' => __('learning.audio_required')]);
        }
        if ($kind === 'methods' && $data['active'] && ! trim($data['account_details'] ?? '')) {
            return back()->withInput()->withErrors(['account_details' => __('learning.account_required')]);
        }
        if ($kind === 'plans') {
            $parts = explode('.', $data['price']);
            $data['price_minor'] = ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
            $data['approved'] = $r->boolean('approved');
            unset($data['price']);
        }
        $oldPath = $kind === 'practice' ? ($item->audio_path ?? null) : ($item->path ?? null);
        $newPath = null;
        $questionFiles = ['new' => [], 'old' => []];
        if ($kind === 'practice-questions') {
            foreach (['image', 'audio'] as $type) {
                $current = $item->{$type.'_path'} ?? null;
                if ($r->hasFile($type)) {
                    $stored = $r->file($type)->store('practice-questions', 'local');
                    $questionFiles['new'][] = $stored;
                    $data[$type.'_path'] = $stored;
                    $data[$type.'_mime'] = $r->file($type)->getMimeType();
                    if ($current) {
                        $questionFiles['old'][] = $current;
                    }
                } elseif ($current && $r->boolean('remove_'.$type)) {
                    $data[$type.'_path'] = $data[$type.'_mime'] = null;
                    $questionFiles['old'][] = $current;
                }
                unset($data[$type], $data['remove_'.$type]);
            }
        }
        if ($kind === 'practice') {
            if ($r->hasFile('audio')) {
                $newPath = $r->file('audio')->store('practice-audio', 'local');
                $data['audio_path'] = $newPath;
                $data['audio_mime'] = $r->file('audio')->getMimeType();
            }
            unset($data['audio']);
        }
        if ($kind === 'lessons') {
            if ($data['type'] === 'pdf' && $r->hasFile('file')) {
                $newPath = $r->file('file')->store('learning', 'local');
                $data['path'] = $newPath;
                $data['original_name'] = $r->file('file')->getClientOriginalName();
            }
            if ($data['type'] === 'text') {
                $data['path'] = null;
                $data['original_name'] = null;
            }
            unset($data['file']);
        }
        $levelIds = $data['level_ids'] ?? [];
        unset($data['level_ids']);
        try {
            DB::transaction(function () use (&$id, $data, $levelIds, $kind) {
                if ($id) {
                    DB::table(self::TABLES[$kind])->where('id', $id)->update($data + ['updated_at' => now()]);
                } else {
                    $id = DB::table(self::TABLES[$kind])->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
                }
                if ($kind === 'plans') {
                    DB::table('plan_levels')->where('plan_id', $id)->delete();
                    foreach ($levelIds as $levelId) {
                        DB::table('plan_levels')->insert(['plan_id' => $id, 'level_id' => $levelId]);
                    }
                }
                $this->learning->audit('learning.'.$kind.'.saved', (string) $id);
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            Storage::disk('local')->delete($questionFiles['new']);
            throw $e;
        }
        Storage::disk('local')->delete($questionFiles['old']);
        if ($oldPath && ($newPath || ($data['type'] ?? null) === 'text')) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect('/admin/learning/'.$kind)->with('success', __('academy.saved'));
    }

    public function delete(string $kind, int $id)
    {
        abort_unless(isset(self::TABLES[$kind]) && $kind !== 'levels', 404);
        $item = DB::table(self::TABLES[$kind])->where('id', $id)->firstOrFail();
        $questionFiles = $kind === 'practice' ? DB::table('practice_questions')->where('test_id', $id)->get(['image_path', 'audio_path'])->flatMap(fn ($q) => [$q->image_path, $q->audio_path])->filter()->all() : [];
        DB::table(self::TABLES[$kind])->where('id', $id)->delete();
        Storage::disk('local')->delete($questionFiles);
        if ($kind === 'lessons' && $item->path) {
            Storage::disk('local')->delete($item->path);
        }
        if ($kind === 'practice' && $item->audio_path) {
            Storage::disk('local')->delete($item->audio_path);
        }
        if ($kind === 'practice-questions') {
            Storage::disk('local')->delete(array_filter([$item->image_path, $item->audio_path]));
        }
        $this->learning->audit('learning.'.$kind.'.deleted', (string) $id);

        return back()->with('success', __('academy.saved'));
    }

    public function requests(Request $r)
    {
        $query = DB::table('transfer_requests')->join('users', 'users.id', '=', 'transfer_requests.user_id')->select('transfer_requests.*', 'users.name', 'users.email');
        if (in_array($r->query('status'), ['pending', 'approved', 'rejected'], true)) {
            $query->where('transfer_requests.status', $r->query('status'));
        }

        return view('learning.admin.requests', ['requests' => $query->latest('transfer_requests.id')->paginate(25)]);
    }

    public function inspect(int $id)
    {
        return view('learning.admin.request', ['transfer' => DB::table('transfer_requests')->where('id', $id)->firstOrFail(), 'learning' => $this->learning]);
    }

    public function review(Request $r, int $id)
    {
        $data = $r->validate(['decision' => 'required|in:approved,rejected', 'review_note' => 'nullable|string|max:1000', 'confirmed' => 'accepted']);
        $this->learning->review($id, $r->user(), $data['decision'], $data['review_note'] ?? null);

        return back()->with('success', __('academy.saved'));
    }

    public function subscription(Request $r, int $id)
    {
        $data = $r->validate(['action' => 'required|in:cancel,extend']);
        $this->learning->manageSubscription($id, $data['action']);

        return back()->with('success', __('academy.saved'));
    }
}
