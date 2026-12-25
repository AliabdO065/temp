<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Self-practice simulation: timed tests per skill. Additive only; no existing table is changed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_tests', function (Blueprint $t) {
            $t->id();
            $t->string('skill'); // reading, listening, writing, speaking
            $t->foreignId('level_id')->nullable()->constrained('learning_levels')->restrictOnDelete(); // null = free trial for every student
            $t->json('translations'); // title, body (instructions/passage), answer (model answer)
            $t->unsignedSmallInteger('duration_minutes')->default(20);
            $t->string('audio_path')->nullable();
            $t->string('audio_mime')->nullable();
            $t->boolean('active')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
            $t->index(['active', 'skill']);
        });
        Schema::create('practice_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('test_id')->constrained('practice_tests')->cascadeOnDelete();
            $t->json('translations'); // title + options A-D
            $t->string('correct_answer', 1);
            $t->unsignedInteger('points')->default(1);
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('practice_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('test_id')->nullable()->constrained('practice_tests')->nullOnDelete();
            $t->json('snapshot'); // test + questions as they were when the attempt started
            $t->json('answers')->nullable();
            $t->text('text_answer')->nullable();
            $t->string('recording_path')->nullable();
            $t->string('recording_mime')->nullable();
            $t->unsignedInteger('score')->nullable();
            $t->unsignedInteger('possible')->nullable();
            $t->unsignedTinyInteger('percentage')->nullable();
            $t->dateTime('deadline_at');
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        foreach (['practice_attempts', 'practice_questions', 'practice_tests'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
