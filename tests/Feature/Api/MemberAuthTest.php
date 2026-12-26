<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class MemberAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_accepts_an_optional_referral_code(): void
    {
        $referrer = User::factory()->create(['friend_code' => 'INVITE123']);

        $withoutCode = $this->postJson('/api/v1/members/signup', [
            'name' => 'Avery', 'email' => 'avery@example.com',
        ])->assertCreated();
        $this->assertNull(User::findOrFail($withoutCode->json('user.id'))->referred_by_user_id);

        $withCode = $this->postJson('/api/v1/members/signup', [
            'name' => 'Blair', 'email' => 'blair@example.com', 'referralCode' => ' INVITE123 ',
        ])->assertCreated();
        $this->assertSame($referrer->id, User::findOrFail($withCode->json('user.id'))->referred_by_user_id);
        $this->assertDatabaseHas('friends', [
            'user_id' => min($referrer->id, $withCode->json('user.id')),
            'friend_id' => max($referrer->id, $withCode->json('user.id')),
        ]);

        $this->postJson('/api/v1/members/signup', [
            'name' => 'Casey', 'email' => 'casey@example.com', 'referralCode' => 'unknown',
        ])->assertUnprocessable()->assertJsonValidationErrors('referralCode');
        $this->assertDatabaseMissing('users', ['email' => 'casey@example.com']);
    }

    public function test_signup_starts_a_provisional_session_and_sends_a_verification_link(): void
    {
        Event::fake([MessageSent::class]);
        $response = $this->postJson('/api/v1/members/signup', [
            'name' => 'Avery',
            'email' => 'AVERY@example.com',
        ])->assertCreated()
            ->assertJsonPath('user.email', 'avery@example.com')
            ->assertJsonPath('user.emailVerified', false)
            ->assertJsonPath('user.profileComplete', false)
            ->assertJsonStructure(['token', 'user' => ['id', 'formattedKrooId', 'registeredAt']]);

        $id = $response->json('user.id');
        $message = Event::dispatched(MessageSent::class)->sole()[0]->message;
        $html = $message->getHtmlBody();
        $this->assertSame('avery@example.com', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Welcome, Avery!', $html);
        $this->assertStringContainsString('VERIFY MY EMAIL', $html);
        $this->assertCount(2, $message->getAttachments());
        $this->assertSame(1, preg_match('~href="([^"]+/members/[^"]+/verify-email\?[^"]+)"~', $html, $matches));
        $url = html_entity_decode($matches[1]);
        $this->assertStringContainsString($url, $message->getTextBody());
        $this->assertStringContainsString(route('website.terms'), $html);
        $this->get(route('website.terms'))->assertOk()->assertSee('Acceptance of Terms');
        $this->withToken($response->json('token'))->getJson('/api/v1/me/travel-state')->assertOk();
        $this->postJson('/api/v1/members/signup', ['name' => 'Avery', 'email' => 'avery@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->get("/members/{$id}/verify-email")->assertForbidden();
        $this->get($url)->assertOk();
        $this->assertTrue(User::findOrFail($id)->hasVerifiedEmail());
    }

    public function test_deleted_passport_email_can_be_registered_again(): void
    {
        $signup = ['name' => 'Avery', 'email' => 'AVERY@example.com'];
        $first = $this->postJson('/api/v1/members/signup', $signup)->assertCreated();
        $this->withToken($first->json('token'))->deleteJson('/api/v1/profile')->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $first->json('user.id')]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $first->json('user.id')]);

        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $second = $this->postJson('/api/v1/members/signup', $signup)->assertCreated()
            ->assertJsonPath('user.email', 'avery@example.com')
            ->assertJsonPath('user.emailVerified', false);
        $this->assertNotSame($first->json('user.id'), $second->json('user.id'));
        $this->assertNotSame($first->json('user.krooId'), $second->json('user.krooId'));
    }

    public function test_code_signs_into_the_existing_passport_once(): void
    {
        Event::fake([MessageSent::class]);
        $user = User::factory()->unverified()->create(['email' => 'avery@example.com']);

        $this->postJson('/api/v1/members/sign-in/code', ['email' => $user->email])->assertOk();
        $sent = Event::dispatched(MessageSent::class)->sole()[0];
        // The array mailer can accept an embedded file without reading it until serialization.
        $this->assertStringContainsString('image/png', $sent->message->toString());
        $this->assertStringContainsString($sent->data['code'], $sent->message->getHtmlBody());
        $data = ['email' => $user->email, 'code' => $sent->data['code']];
        $this->postJson('/api/v1/members/sign-in/verify', $data)->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.emailVerified', true)
            ->assertJsonStructure(['token']);
        $this->postJson('/api/v1/members/sign-in/verify', $data)->assertUnprocessable();
    }

    public function test_historically_shared_email_does_not_select_an_arbitrary_passport(): void
    {
        Event::fake([MessageSent::class]);
        User::factory()->count(2)->create(['email' => 'shared@example.com']);

        $this->postJson('/api/v1/members/sign-in/code', ['email' => 'shared@example.com'])->assertOk();
        Event::assertNotDispatched(MessageSent::class);
    }
}
