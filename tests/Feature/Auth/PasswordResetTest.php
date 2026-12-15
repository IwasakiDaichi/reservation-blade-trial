<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_link_can_be_requested_with_mixed_case_email_input(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'case-sensitive@example.com']);

        $this->post('/forgot-password', ['email' => 'Case-Sensitive@Example.Com'])
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT));

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_walk_in_reset_request_sends_no_email_and_uses_the_generic_public_response(): void
    {
        Notification::fake();
        $walkIn = User::where('email', 'reservations@e.ubaguio.edu')->firstOrFail();

        $walkInResponse = $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => strtoupper($walkIn->email)]);
        $unknownResponse = $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'unknown@example.com']);

        $walkInResponse->assertSessionHas('status', __(Password::RESET_LINK_SENT));
        $unknownResponse->assertSessionHas('status', __(Password::RESET_LINK_SENT));
        Notification::assertNotSentTo($walkIn, ResetPassword::class);
        Notification::assertNothingSent();
    }

    public function test_walk_in_cannot_complete_an_existing_password_reset_token(): void
    {
        $walkIn = User::where('email', 'reservations@e.ubaguio.edu')->firstOrFail();
        $walkIn->forceFill(['password' => Hash::make('Original-Walkin-Password-123')])->save();
        $originalHash = $walkIn->fresh()->password;
        $token = Password::createToken($walkIn);

        $this->from('/reset-password/'.$token)
            ->post('/reset-password', [
                'token' => $token,
                'email' => $walkIn->email,
                'password' => 'Replacement-Walkin-Password-456',
                'password_confirmation' => 'Replacement-Walkin-Password-456',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame($originalHash, $walkIn->fresh()->password);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_password_can_be_reset_with_uppercase_email_input(): void
    {
        $user = User::factory()->create(['email' => 'case-sensitive@example.com']);
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'CASE-SENSITIVE@EXAMPLE.COM',
            'password' => 'New-Password-123',
            'password_confirmation' => 'New-Password-123',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('New-Password-123', $user->fresh()->password));
    }
}
