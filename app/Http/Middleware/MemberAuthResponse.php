<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class MemberAuthResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->is(
            'api/v1/members/signup',
            'api/v1/members/sign-in/code',
            'api/v1/members/sign-in/verify',
        )) {
            return $next($request);
        }

        $request->headers->set('Accept', 'application/json');
        $response = $next($request);
        $id = $request->attributes->get('request_id') ?? (string) Str::ulid();
        $status = $response->getStatusCode();
        $context = [
            'request_id' => $id,
            'path' => $request->path(),
            'status' => $status,
            'ios' => $request->header('X-Kroo-Platform') === 'ios',
        ];

        if (! json_validate((string) $response->getContent())) {
            Log::warning('Non-JSON member authentication response', $context);
            $retry = $response->headers->get('Retry-After');
            $response = response()->json([
                'message' => $status === 429
                    ? 'Too many attempts. Please wait before trying again.'
                    : 'Kroo could not complete this request. Please try again.',
                'requestId' => $id,
            ], $status >= 400 ? $status : 500);
            if ($retry !== null) {
                $response->headers->set('Retry-After', $retry);
            }
        } else {
            Log::info('Member authentication response', $context);
        }

        $response->headers->set('X-Request-Id', $id);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
