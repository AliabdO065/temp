<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LearningSeeder extends Seeder
{
    /** Set by academy:demo-content to add the labelled sample lessons on a server too. */
    public bool $force = false;

    public function run(): void
    {
        $demo = $this->force || app()->environment(['local', 'testing']);
        $data = json_decode(file_get_contents(resource_path('data/learning-demo.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['levels'] as $level) {
            DB::table('learning_levels')->insertOrIgnore(['id' => $level['position'], 'position' => $level['position'], 'min_score' => $level['min_score'], 'translations' => json_encode($level['translations'], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
            if (! $demo) {
                continue;
            }
            foreach (['text', 'pdf'] as $type) {
                $id = ($level['position'] - 1) * 2 + ($type === 'text' ? 1 : 2);
                if (DB::table('learning_lessons')->where('id', $id)->exists()) {
                    continue;
                }
                $translations = [];
                foreach (['ar', 'en', 'fr', 'es'] as $locale) {
                    $translations[$locale] = ['title' => ($type === 'pdf' ? 'PDF · ' : '').$level['translations'][$locale]['title'], 'body' => $level['translations'][$locale]['body']."\n\nBonjour ! Je m’appelle Sara.\nPrésentez-vous en trois phrases.\nÉcrivez votre objectif pour cette semaine."];
                }
                $path = null;
                if ($type === 'pdf') {
                    $path = 'learning/demo-level-'.$level['position'].'.pdf';
                    if (! Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->put($path, file_get_contents(resource_path('demo/french-practice.pdf')));
                    }
                }
                DB::table('learning_lessons')->insert(['id' => $id, 'level_id' => $level['position'], 'translations' => json_encode($translations, JSON_UNESCAPED_UNICODE), 'type' => $type, 'path' => $path, 'original_name' => $type === 'pdf' ? 'french-practice.pdf' : null, 'active' => true, 'sort_order' => $type === 'text' ? 1 : 2, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach ($data['questions'] as $i => [$title,$options,$correct]) {
            $translations = [];
            foreach (['ar', 'en', 'fr', 'es'] as $locale) {
                $translations[$locale] = ['title' => $title, 'A' => $options[0], 'B' => $options[1], 'C' => $options[2], 'D' => $options[3]];
            }
            DB::table('placement_questions')->insertOrIgnore(['id' => $i + 1, 'translations' => json_encode($translations, JSON_UNESCAPED_UNICODE), 'correct_answer' => $correct, 'points' => 2, 'skill' => 'grammar', 'active' => $demo, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($data['plans'] as $i => $plan) {
            if (DB::table('subscription_plans')->where('id', $i + 1)->exists()) {
                continue;
            }
            DB::table('subscription_plans')->insert(['id' => $i + 1, 'translations' => json_encode($plan['translations'], JSON_UNESCAPED_UNICODE), 'price_minor' => $plan['price_minor'], 'currency' => 'USD', 'duration_days' => $plan['duration_days'], 'active' => $demo, 'approved' => false, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($plan['levels'] as $id) {
                DB::table('plan_levels')->insert(['plan_id' => $i + 1, 'level_id' => $id]);
            }
        }
        foreach (['Vodafone Cash', 'Orange Cash', 'InstaPay', 'Bank transfer / IBAN'] as $i => $name) {
            $translations = [];
            foreach (['ar', 'en', 'fr', 'es'] as $locale) {
                $translations[$locale] = ['title' => $name, 'body' => ''];
            }
            DB::table('payment_methods')->insertOrIgnore(['id' => $i + 1, 'translations' => json_encode($translations, JSON_UNESCAPED_UNICODE), 'account_details' => '', 'active' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
