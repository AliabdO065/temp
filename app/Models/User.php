<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    protected $attributes = ['active' => true, 'role' => 'student', 'locale' => 'fr', 'timezone' => 'UTC'];

    protected $fillable = ['name', 'email', 'password', 'locale', 'timezone'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime', 'active' => 'boolean', 'consented_at' => 'datetime'];
    }

    /** Without a configured mail service no link can arrive, so confirmation is only required once email is enabled. */
    public function hasVerifiedEmail(): bool
    {
        return ! config('academy.email_enabled') || ! is_null($this->email_verified_at);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
