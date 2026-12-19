<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MemberAuthResponseTest extends TestCase
{
    public function test_signup_validation_returns_json_without_an_accept_header(): void
    {
        $this->withHeader('X-Kroo-Platform', 'ios')->post('/api/v1/members/signup')
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email'])
            ->assertHeader('X-Request-Id')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_html_cannot_be_mistaken_for_a_successful_signup(): void
    {
        Route::post('/api/v1/members/signup', fn () => response('<html>Internal details</html>'));

        $response = $this->postJson('/api/v1/members/signup');
        $response->assertStatus(500)->assertJsonStructure(['message', 'requestId'])
            ->assertHeader('X-Request-Id', $response->json('requestId'))
            ->assertDontSee('Internal details');
    }

    public function test_sign_in_preserves_the_retry_interval_on_html_throttle_errors(): void
    {
        Route::post('/api/v1/members/sign-in/code', fn () => response('Blocked', 429, ['Retry-After' => '30']));

        $this->postJson('/api/v1/members/sign-in/code')
            ->assertStatus(429)->assertHeader('Retry-After', '30')
            ->assertJsonStructure(['message', 'requestId']);
    }
}
