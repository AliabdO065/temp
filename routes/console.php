<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

Artisan::command('academy:readiness', function () {
    foreach (['Email enabled' => config('academy.email_enabled'), 'PayPal enabled' => config('academy.paypal.enabled'), 'PayPal client' => config('academy.paypal.client_id'), 'PayPal secret' => config('academy.paypal.secret'), 'PayPal webhook' => config('academy.paypal.webhook_id'), 'PayPal merchant' => config('academy.paypal.merchant_id')] as $key => $value) {
        $this->line($key.': '.($value ? 'configured' : 'not configured'));
    }$this->line('Configuration presence only; no external connection is tested. No secrets are printed.');
});
Artisan::command('academy:admin', function () {
    $name = $this->ask('Administrator name');
    $email = $this->ask('Administrator email');
    $password = $this->secret('Password (12+ characters, letters and numbers)');
    $v = validator(compact('name', 'email', 'password'), ['name' => 'required|string|max:120', 'email' => 'required|email|unique:users,email', 'password' => ['required', Password::min(12)->letters()->numbers()]]);
    if ($v->fails()) {
        $this->error(implode(PHP_EOL, $v->errors()->all()));

        return 1;
    }
    $u = new User(['name' => $name, 'email' => $email, 'password' => $password, 'locale' => 'ar', 'timezone' => config('academy.timezone')]);
    $u->role = 'admin';
    $u->email_verified_at = now();
    $u->consented_at = now();
    $u->save();
    $this->info('Administrator created. Password was not printed.');

    return 0;
});

Artisan::command('academy:stage {stage? : Public phase, 1 to 4}', function () {
    $stage = $this->argument('stage');
    if ($stage !== null) {
        if (! in_array((string) $stage, ['1', '2', '3', '4'], true)) {
            $this->error('Stage must be 1, 2, 3 or 4.');

            return 1;
        }
        DB::table('site_settings')->updateOrInsert(['key' => 'public_stage'], ['value' => (string) $stage]);
        DB::table('audit_events')->insert(['action' => 'stage.changed.cli', 'entity' => (string) $stage, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->info('Public stage: '.DB::table('site_settings')->where('key', 'public_stage')->value('value'));

    return 0;
});

/* Labelled sample lessons, placement questions and practice tests for a handover.
   Adds only what is missing; never edits or deletes existing rows, accounts or uploads. */
Artisan::command('academy:demo-content {--force : Skip the confirmation}', function () {
    if (! $this->option('force') && ! $this->confirm('Add the labelled sample content where it is missing?', true)) {
        return 1;
    }
    $before = ['lessons' => DB::table('learning_lessons')->count(), 'practice' => DB::table('practice_tests')->count()];
    $learning = new \Database\Seeders\LearningSeeder;
    $learning->force = true;
    $learning->run();
    $practice = new \Database\Seeders\PracticeSeeder;
    $practice->force = true;
    $practice->run();
    $placement = 0;
    if (! DB::table('placement_questions')->where('active', true)->exists()) {
        $placement = DB::table('placement_questions')->update(['active' => true, 'updated_at' => now()]);
    }
    $this->info('Lessons added: '.(DB::table('learning_lessons')->count() - $before['lessons']));
    $this->info('Practice tests added: '.(DB::table('practice_tests')->count() - $before['practice']));
    $this->info('Placement questions activated: '.$placement);
    $this->line('Plans, prices and payment methods were not changed: approve them in administration.');

    return 0;
});
