<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CrossPlatformSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_android_signup_then_iphone_sign_in_keeps_both_sessions_on_one_passport(): void
    {
        Event::fake([MessageSent::class]);
        $email = 'traveler@example.com';
        $signup = ['name' => 'Avery', 'email' => $email];
        $ios = ['X-Kroo-Platform' => 'ios'];

        $android = $this->postJson('/api/v1/members/signup', $signup)->assertCreated()
            ->assertJsonPath('user.emailVerified', false);
        $id = $android->json('user.id');
        $krooId = $android->json('user.krooId');
        $this->assertNotEmpty($krooId);

        $this->postJson('/api/v1/members/signup', $signup, $ios)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/members/sign-in/code', ['email' => $email], $ios)->assertOk();
        $sent = Event::dispatched(MessageSent::class)->last()[0];
        $this->assertSame($email, $sent->message->getTo()[0]->getAddress());
        $code = $sent->data['code'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $iphone = $this->postJson('/api/v1/members/sign-in/verify', compact('email', 'code'), $ios)
            ->assertOk()->assertJsonPath('user.emailVerified', true)
            ->assertJsonPath('user.id', $id)->assertJsonPath('user.krooId', $krooId);
        $this->assertNotSame($android->json('token'), $iphone->json('token'));
        $this->assertDatabaseCount('users', 1);

        foreach ([[$iphone, $ios], [$android, []]] as [$session, $headers]) {
            $this->app['auth']->forgetGuards();
            $this->withToken($session->json('token'))->getJson('/api/v1/members/current', $headers)
                ->assertOk()->assertJsonPath('id', $id)->assertJsonPath('krooId', $krooId);
        }
    }
}
