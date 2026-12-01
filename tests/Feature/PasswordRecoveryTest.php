<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_request_a_reset_link_without_revealing_whether_an_email_exists(): void
    {
        Notification::fake();
        $user = $this->user();
        $message = 'If an account exists for that email, password reset instructions will be sent.';

        $this->get('/forgot-password')
            ->assertOk()
            ->assertViewHas('authBootstrap.authPage', 'forgot-password');

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', $message);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', $message);
    }

    public function test_valid_reset_token_changes_password_and_is_consumed(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertViewHas('authBootstrap.authPage', 'reset-password')
            ->assertViewHas('authBootstrap.resetToken', $token)
            ->assertViewHas('authBootstrap.resetEmail', $user->email);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/login')
            ->assertSessionHas('status', 'Your password has been reset. You can now sign in.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_invalid_reset_token_does_not_change_password(): void
    {
        $user = $this->user();

        $this->from(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->post('/reset-password', [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Password Recovery User',
            'email' => 'password-recovery@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
    }
}
