<?php

namespace Database\Seeders;

use App\Models\Content;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(resource_path('data/initial-content.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['settings'] as $key => $value) {
            DB::table('site_settings')->insertOrIgnore(['key' => $key, 'value' => $key === 'public_stage' && app()->environment('testing') ? '4' : $value]);
        }
        $this->call(LearningSeeder::class);
        $this->call(PracticeSeeder::class);
        DB::table('schedule_locks')->insertOrIgnore(['id' => 1, 'name' => 'instructor']);
        foreach ($data['contents'] as $item) {
            if (! Content::where('slug', $item['slug'])->exists()) {
                Content::create($item);
            }
        }
    }
}
