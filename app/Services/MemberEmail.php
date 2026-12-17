<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class MemberEmail
{
    public static function members(string $email): Builder
    {
        return User::whereRaw('lower(email) = ?', [$email]);
    }

    public static function lock(string $email): Lock
    {
        return Cache::lock('kroo-member-email:'.hash('sha256', $email), 15);
    }

    public static function ensureAvailable(string $email, ?string $except = null): void
    {
        if (self::members($email)->when($except, fn (Builder $query) => $query->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['email' => ['This email is already in use. Select Sign in to access your account.']]);
        }
    }
}
