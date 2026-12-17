<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MemberAuthTest extends TestCase
{
    use RefreshDatabase;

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
        Event::assertDispatched(MessageSent::class, fn (MessageSent $event) =>
            str_contains($event->message->getTextBody(), "/members/{$id}/verify-email")
        );
        $this->withToken($response->json('token'))->getJson('/api/v1/me/travel-state')->assertOk();
        $this->postJson('/api/v1/members/signup', ['name' => 'Avery', 'email' => 'avery@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->get("/members/{$id}/verify-email")->assertForbidden();
        $url = URL::temporarySignedRoute('members.verify-email', now()->addHour(), [
            'user' => $id,
            'emailHash' => hash('sha256', 'avery@example.com'),
        ]);
        $this->get($url)->assertOk();
        $this->assertTrue(User::findOrFail($id)->hasVerifiedEmail());
    }

    public function test_code_signs_into_the_existing_passport_once(): void
    {
        Event::fake([MessageSent::class]);
        $user = User::factory()->unverified()->create(['email' => 'avery@example.com']);

        $this->postJson('/api/v1/members/sign-in/code', ['email' => $user->email])->assertOk();
        $sent = Event::dispatched(MessageSent::class)->sole()[0];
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
