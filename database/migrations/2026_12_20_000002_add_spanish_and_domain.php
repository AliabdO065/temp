<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $data = json_decode(file_get_contents(resource_path('data/initial-content.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['settings'] as $key => $value) {
            if (str_ends_with($key, '_es') || $key === 'logo_image') {
                DB::table('site_settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
            }
        }
        DB::table('site_settings')->updateOrInsert(['key' => 'primary_domain'], ['value' => 'https://tcfcanadaacademy.com']);
        foreach ($data['contents'] as $content) {
            $row = DB::table('contents')->where('slug', $content['slug'])->first();
            if (! $row) {
                continue;
            }
            $translations = json_decode($row->translations, true);
            if (! isset($translations['es'])) {
                $translations['es'] = $content['translations']['es'];
                DB::table('contents')->where('id', $row->id)->update(['translations' => json_encode($translations, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    public function down(): void
    { /* Keep owner-edited Spanish content when rolling back application code. */
    }
};
