<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class AcademyMail
{
    public function queue(string $recipient, string $locale, string $subject, string $body, ?string $url = null): int
    {
        $id = DB::table('mail_deliveries')->insertGetId(['recipient' => $recipient, 'locale' => $locale, 'subject' => $subject, 'body' => $body, 'action_url' => $url, 'status' => 'held', 'created_at' => now(), 'updated_at' => now()]);
        if (config('academy.email_enabled')) {
            $this->deliver($id);
        }

        return $id;
    }

    public function user(User $user, string $type, ?string $url = null): int
    {
        return $this->queue($user->email, $user->locale, __('academy.'.$type.'_subject', [], $user->locale), __('academy.'.$type.'_mail', [], $user->locale), $url);
    }

    public function verify(User $user): void
    {
        $this->user($user, 'verify', URL::temporarySignedRoute('account.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    }

    public function deliver(int $id): bool
    {
        $mail = DB::table('mail_deliveries')->find($id);
        if (! $mail || $mail->status === 'sent' || ! config('academy.email_enabled')) {
            return false;
        }
        if (in_array(config('mail.default'), ['log', 'array'])) {
            return false;
        }
        try {
            Mail::send('mail.message', ['delivery' => $mail], fn ($message) => $message->to($mail->recipient)->subject($mail->subject));
            DB::table('mail_deliveries')->where('id', $id)->update(['status' => 'sent', 'error_code' => null, 'updated_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            DB::table('mail_deliveries')->where('id', $id)->update(['status' => 'failed', 'error_code' => class_basename($e), 'updated_at' => now()]);

            return false;
        }
    }
}
