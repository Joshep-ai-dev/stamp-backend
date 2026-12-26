<?php

namespace App\Http\Controllers;

use App\Models\Friend;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\MemberEmail;
use App\Services\KrooId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MemberAuthController extends Controller
{
    public function signup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'referralCode' => ['nullable', 'string', 'max:200'],
        ]);
        $email = strtolower($data['email']);
        $referralCode = trim($data['referralCode'] ?? '');
        $referrer = null;
        if ($referralCode !== '') {
            $referralCode = preg_replace('#^stampo://friend/#', '', $referralCode);
            $krooId = KrooId::parse($referralCode);
            $referrer = User::where('friend_code', $referralCode)
                ->when($krooId, fn ($query) => $query->orWhere('kroo_id', $krooId))
                ->first();
            if (! $referrer) {
                throw ValidationException::withMessages(['referralCode' => 'This referral code is not valid. Please check your code.']);
            }
        }
        [$user, $token] = MemberEmail::lock($email)
            ->block(5, fn () => DB::transaction(function () use ($data, $email, $referrer): array {
                MemberEmail::ensureAvailable($email);

                $user = User::create([
                    'name' => $data['name'],
                    'email' => $email,
                    'password' => Str::random(64),
                    'email_opt_in' => false,
                    'referred_by_user_id' => $referrer?->id,
                ]);
                if ($referrer) {
                    Friend::firstOrCreate([
                        'user_id' => min($referrer->id, $user->id),
                        'friend_id' => max($referrer->id, $user->id),
                    ]);
                }

                return [$user, $user->createToken('Kroo mobile app')->plainTextToken];
            }));

        $link = URL::temporarySignedRoute('members.verify-email', now()->addDay(), [
            'user' => $user->id,
            'emailHash' => hash('sha256', $email),
        ]);
        try {
            Mail::send([
                'html' => 'emails.welcome',
                'text' => 'emails.welcome-text',
            ], [
                'firstName' => $user->name,
                'verificationUrl' => $link,
            ], fn ($message) => $message->to($email)->subject('Welcome to Kroo'));
        } catch (Throwable $error) {
            report($error);
        }

        return response()->json(['token' => $token, 'user' => new UserResource($user)], 201);
    }

    public function requestCode(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $key = $this->codeKey($email);
        $sendKey = $key.':send';
        abort_if(RateLimiter::tooManyAttempts($sendKey, 3), 429, 'Please wait before requesting another code.');
        RateLimiter::hit($sendKey, 600);

        $members = MemberEmail::members($email)->limit(2)->get();
        if ($members->count() === 1) {
            $code = (string) random_int(100000, 999999);
            Cache::lock($key.':lock', 10)->block(5, function () use ($key, $members, $code): void {
                $expiresAt = now()->addMinutes(10);
                Cache::put($key, [
                    'userId' => $members->sole()->id,
                    'hash' => Hash::make($code),
                    'attempts' => 0,
                    'expiresAt' => $expiresAt,
                ], $expiresAt);
            });
            Mail::send([
                'html' => 'emails.verification-code',
                'text' => 'emails.verification-code-text',
            ], ['code' => $code, 'purpose' => 'sign-in'],
                fn ($message) => $message->to($email)->subject('Your Kroo verification code'));
        }

        return response()->json(['message' => 'If this email can be used to sign in, a code will arrive shortly.']);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $code = (string) $request->validate(['code' => ['required', 'digits:6']])['code'];
        $key = $this->codeKey($email);
        $session = Cache::lock($key.':lock', 10)->block(5, function () use ($email, $key, $code): ?array {
            $record = Cache::get($key);
            if (! $record || $record['attempts'] >= 5) {
                return null;
            }
            if (! Hash::check($code, $record['hash'])) {
                $record['attempts']++;
                Cache::put($key, $record, $record['expiresAt']);

                return null;
            }

            $session = DB::transaction(function () use ($email, $record): ?array {
                $members = MemberEmail::members($email)->limit(2)->lockForUpdate()->get();
                if ($members->count() !== 1 || $members->sole()->id !== $record['userId']) {
                    return null;
                }
                $user = $members->sole();
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }

                return ['token' => $user->createToken('Kroo mobile app')->plainTextToken, 'user' => new UserResource($user)];
            });
            Cache::forget($key);

            return $session;
        });
        if ($session === null) {
            throw ValidationException::withMessages(['code' => ['The verification code is invalid or expired.']]);
        }

        return response()->json($session);
    }

    public function verifyEmail(Request $request, string $user): Response
    {
        DB::transaction(function () use ($request, $user): void {
            $member = User::lockForUpdate()->findOrFail($user);
            abort_unless(hash_equals(hash('sha256', (string) $member->email), $request->string('emailHash')->toString()), 403);
            if (! $member->hasVerifiedEmail()) {
                $member->markEmailAsVerified();
            }
        });

        return response('Your email is verified. You can return to Kroo.')
            ->header('Cache-Control', 'no-store');
    }

    private function email(Request $request): string
    {
        return strtolower($request->validate(['email' => ['required', 'email:rfc', 'max:255']])['email']);
    }

    private function codeKey(string $email): string
    {
        return 'kroo-sign-in:'.hash('sha256', $email);
    }
}
