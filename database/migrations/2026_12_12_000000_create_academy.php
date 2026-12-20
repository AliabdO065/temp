<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('student');
            $t->string('locale', 2)->default('fr');
            $t->string('timezone')->default('UTC');
            $t->boolean('active')->default(true);
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamp('consented_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('contents', function (Blueprint $t) {
            $t->id();
            $t->string('kind');
            $t->string('slug')->unique();
            $t->string('status')->default('draft');
            $t->boolean('approved')->default(false);
            $t->json('translations');
            $t->json('details')->nullable();
            $t->string('image')->nullable();
            $t->string('skill')->default('all');
            $t->string('course_type')->default('individual');
            $t->string('format')->default('online');
            $t->unsignedInteger('price_minor')->nullable();
            $t->string('currency', 3)->default('CAD');
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['kind', 'status', 'approved']);
        });
        Schema::create('site_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
        });
        Schema::create('schedule_locks', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('availability_rules', function (Blueprint $t) {
            $t->id();
            $t->integer('weekday');
            $t->string('start_time');
            $t->string('end_time');
            $t->integer('duration_minutes');
            $t->string('timezone');
            $t->boolean('active')->default(true);
        });
        Schema::create('blocked_dates', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('reason')->nullable();
        });
        Schema::create('lesson_slots', function (Blueprint $t) {
            $t->id();
            $t->dateTime('starts_at')->unique();
            $t->dateTime('ends_at');
            $t->boolean('available')->default(true);
            $t->index(['available', 'starts_at']);
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
            $t->foreignId('slot_id')->constrained('lesson_slots')->restrictOnDelete();
            $t->foreignId('active_slot_id')->nullable()->unique()->constrained('lesson_slots')->restrictOnDelete();
            $t->string('timezone');
            $t->string('phone')->nullable();
            $t->string('status')->default('pending');
            $t->text('notes')->nullable();
            $t->string('meeting_url')->nullable();
            $t->timestamp('hold_expires_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('content_id')->constrained('contents')->restrictOnDelete();
            $t->string('paypal_order_id')->nullable()->unique();
            $t->string('capture_id')->nullable()->unique();
            $t->unsignedInteger('amount_minor');
            $t->string('currency', 3);
            $t->string('status')->default('pending');
            $t->string('provider')->default('paypal');
            $t->string('refund_id')->nullable()->unique();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('payment_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_id')->unique();
            $t->string('event_type');
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('received');
            $t->timestamps();
        });
        Schema::create('enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('content_id')->constrained('contents')->restrictOnDelete();
            $t->foreignId('payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->string('status')->default('active');
            $t->timestamps();
            $t->unique(['user_id', 'content_id']);
        });
        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $t->string('title');
            $t->string('path');
            $t->string('original_name');
            $t->timestamps();
        });
        Schema::create('contact_messages', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('phone')->nullable();
            $t->string('subject');
            $t->text('message');
            $t->string('locale', 2);
            $t->boolean('consent');
            $t->boolean('read')->default(false);
            $t->timestamps();
        });
        Schema::create('mail_deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('recipient');
            $t->string('locale', 2);
            $t->string('subject');
            $t->text('body');
            $t->string('action_url')->nullable();
            $t->string('status')->default('held');
            $t->string('error_code')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->string('entity')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'mail_deliveries', 'contact_messages', 'materials', 'enrollments', 'payment_events', 'payments', 'bookings', 'lesson_slots', 'blocked_dates', 'availability_rules', 'schedule_locks', 'site_settings', 'contents', 'password_reset_tokens', 'users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
