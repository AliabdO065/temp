<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_levels', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('position')->unique();
            $t->json('translations');
            $t->unsignedTinyInteger('min_score')->default(0);
            $t->timestamps();
        });
        Schema::create('learning_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained('learning_levels')->restrictOnDelete();
            $t->json('translations');
            $t->string('type')->default('text');
            $t->string('path')->nullable();
            $t->string('original_name')->nullable();
            $t->boolean('active')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('subscription_plans', function (Blueprint $t) {
            $t->id();
            $t->json('translations');
            $t->unsignedInteger('price_minor');
            $t->string('currency', 3)->default('USD');
            $t->unsignedInteger('duration_days');
            $t->boolean('active')->default(false);
            $t->boolean('approved')->default(false);
            $t->timestamps();
        });
        Schema::create('plan_levels', function (Blueprint $t) {
            $t->foreignId('plan_id')->constrained('subscription_plans')->cascadeOnDelete();
            $t->foreignId('level_id')->constrained('learning_levels')->restrictOnDelete();
            $t->primary(['plan_id', 'level_id']);
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->json('translations');
            $t->text('account_details')->nullable();
            $t->boolean('active')->default(false);
            $t->timestamps();
        });
        Schema::create('transfer_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $t->foreignId('method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $t->json('snapshot');
            $t->unsignedInteger('amount_minor');
            $t->string('currency', 3);
            $t->string('payer_name');
            $t->string('transaction_reference')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_path');
            $t->string('proof_mime');
            $t->string('status')->default('pending');
            $t->text('review_note')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('request_id')->unique()->constrained('transfer_requests')->restrictOnDelete();
            $t->json('level_ids');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status')->default('active');
            $t->timestamps();
            $t->index(['user_id', 'status', 'ends_at']);
        });
        Schema::create('placement_questions', function (Blueprint $t) {
            $t->id();
            $t->json('translations');
            $t->string('correct_answer', 1);
            $t->unsignedInteger('points')->default(1);
            $t->string('skill')->default('grammar');
            $t->boolean('active')->default(false);
            $t->timestamps();
        });
        Schema::create('placement_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('questions_snapshot');
            $t->json('answers')->nullable();
            $t->unsignedInteger('score')->nullable();
            $t->unsignedInteger('possible')->nullable();
            $t->unsignedTinyInteger('percentage')->nullable();
            $t->foreignId('level_id')->nullable()->constrained('learning_levels')->restrictOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        foreach (['placement_attempts', 'placement_questions', 'subscriptions', 'transfer_requests', 'payment_methods', 'plan_levels', 'subscription_plans', 'learning_lessons', 'learning_levels'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
