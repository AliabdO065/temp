<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Exam-format practice: a document, picture or recording per question, training/exam modes and monthly topics.
// Additive only: new nullable columns, nothing existing is changed or removed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practice_questions', function (Blueprint $t) {
            $t->string('image_path')->nullable(); // translations also carry body (document) and explanation
            $t->string('image_mime')->nullable();
            $t->string('audio_path')->nullable();
            $t->string('audio_mime')->nullable();
        });
        Schema::table('practice_tests', function (Blueprint $t) {
            $t->date('topic_month')->nullable(); // month a writing/speaking topic belongs to on the public topics page
        });
        Schema::table('practice_attempts', function (Blueprint $t) {
            $t->string('mode', 10)->default('exam'); // exam (timed, results at the end) or training (answers shown at once)
        });
    }

    public function down(): void
    {
        Schema::table('practice_attempts', fn (Blueprint $t) => $t->dropColumn('mode'));
        Schema::table('practice_tests', fn (Blueprint $t) => $t->dropColumn('topic_month'));
        Schema::table('practice_questions', fn (Blueprint $t) => $t->dropColumn(['image_path', 'image_mime', 'audio_path', 'audio_mime']));
    }
};
