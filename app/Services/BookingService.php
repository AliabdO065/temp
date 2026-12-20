<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable as Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    private function locked(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::table('schedule_locks')->where('id', 1)->update(['name' => 'instructor']);
        }DB::table('schedule_locks')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    public function reserve(User $user, array $data): int
    {
        $id = DB::transaction(function () use ($user, $data) {
            $this->locked();
            $slot = DB::table('lesson_slots')->where('id', $data['slot_id'])->lockForUpdate()->first();
            if (! $slot || ! $slot->available || Carbon::parse($slot->starts_at, 'UTC')->isPast() || DB::table('bookings')->where('active_slot_id', $slot->id)->exists()) {
                throw ValidationException::withMessages(['slot_id' => __('academy.slot_taken')]);
            }

            return DB::table('bookings')->insertGetId(['user_id' => $user->id, 'content_id' => $data['content_id'] ?? null, 'slot_id' => $slot->id, 'active_slot_id' => $slot->id, 'timezone' => $data['timezone'], 'phone' => $data['phone'] ?? null, 'status' => 'pending', 'notes' => $data['notes'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        app(AcademyMail::class)->user($user, 'booking', url('/account/bookings'));

        return $id;
    }

    public function update(int $id, array $data): void
    {
        $user = DB::transaction(function () use ($id, $data) {
            $this->locked();
            $booking = DB::table('bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            $slot = DB::table('lesson_slots')->where('id', $data['slot_id'] ?? $booking->slot_id)->lockForUpdate()->firstOrFail();
            $active = ! in_array($data['status'], ['cancelled', 'completed']);
            if ($active && (! $slot->available || DB::table('bookings')->where('active_slot_id', $slot->id)->where('id', '!=', $id)->exists())) {
                throw ValidationException::withMessages(['slot_id' => __('academy.slot_taken')]);
            }
            DB::table('bookings')->where('id', $id)->update(['slot_id' => $slot->id, 'active_slot_id' => $active ? $slot->id : null, 'status' => $data['status'], 'meeting_url' => $data['meeting_url'] ?? $booking->meeting_url, 'updated_at' => now()]);

            return User::findOrFail($booking->user_id);
        }, 3);
        app(AcademyMail::class)->user($user, 'booking', url('/account/bookings'));
    }

    public function generate(): int
    {
        return DB::transaction(function () {
            $this->locked();
            $count = 0;
            $rules = DB::table('availability_rules')->where('active', true)->get();
            foreach ($rules as $rule) {
                for ($i = 1; $i <= 14; $i++) {
                    $date = Carbon::now($rule->timezone)->startOfDay()->addDays($i);
                    if ($date->isoWeekday() !== $rule->weekday || DB::table('blocked_dates')->where('date', $date->format('Y-m-d'))->exists()) {
                        continue;
                    }
                    $start = Carbon::parse($date->format('Y-m-d').' '.$rule->start_time, $rule->timezone);
                    $end = Carbon::parse($date->format('Y-m-d').' '.$rule->end_time, $rule->timezone);
                    while ($start->addMinutes($rule->duration_minutes)->lte($end)) {
                        $utc = $start->utc();
                        $until = $start->addMinutes($rule->duration_minutes)->utc();
                        $overlap = DB::table('lesson_slots')->where('starts_at', '<', $until->format('Y-m-d H:i:s'))->where('ends_at', '>', $utc->format('Y-m-d H:i:s'))->exists();
                        if (! $overlap) {
                            DB::table('lesson_slots')->insert(['starts_at' => $utc->format('Y-m-d H:i:s'), 'ends_at' => $until->format('Y-m-d H:i:s'), 'available' => true]);
                            $count++;
                        }
                        $start = $start->addMinutes($rule->duration_minutes);
                    }
                }
            }

            return $count;
        }, 3);
    }

    public function block(string $date, ?string $reason): void
    {
        DB::transaction(function () use ($date, $reason) {
            $this->locked();
            $zone = app(Site::class)->get('academy_timezone', 'UTC');
            $start = Carbon::parse($date, $zone)->startOfDay()->utc();
            $end = $start->setTimezone($zone)->addDay()->utc();
            $slots = DB::table('lesson_slots')->where('starts_at', '>=', $start)->where('starts_at', '<', $end)->pluck('id');
            if (DB::table('bookings')->whereIn('active_slot_id', $slots)->exists()) {
                throw ValidationException::withMessages(['date' => __('academy.slot_taken')]);
            }
            DB::table('blocked_dates')->updateOrInsert(['date' => $date], ['reason' => $reason]);
            DB::table('lesson_slots')->whereIn('id', $slots)->update(['available' => false]);
        });
    }
}
