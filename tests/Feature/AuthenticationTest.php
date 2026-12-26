<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_receives_verification_notification(): void
    {
        Notification::fake();

        $response = $this->post('http://account.zy4.test/register', [
            'name' => 'Customer One',
            'email' => 'Customer@Example.test',
            'password' => 'secure-password-123',
            'password_confirmation' => 'secure-password-123',
        ]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'customer@example.test', 'is_admin' => false, 'email_verified_at' => null]);
        Notification::assertSentTo(User::where('email', 'customer@example.test')->first(), VerifyEmail::class);
    }

    public function test_customer_can_login_and_logout(): void
    {
        $user = User::create([
            'name' => 'Customer Two',
            'email' => 'customer2@example.test',
            'password' => 'secure-password-123',
            'email_verified_at' => now(),
        ]);

        $this->post('http://account.zy4.test/login', [
            'email' => $user->email,
            'password' => 'secure-password-123',
        ])->assertRedirect(route('panel.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post('http://account.zy4.test/logout')->assertRedirect(route('panel.login'));
        $this->assertGuest();
    }

    public function test_unverified_customer_is_redirected_to_verification_notice(): void
    {
        $user = User::create(['name' => 'Unverified', 'email' => 'unverified@example.test', 'password' => 'secure-password-123']);

        $this->actingAs($user)
            ->get('http://account.zy4.test/dashboard')
            ->assertRedirect(route('verification.notice'));
    }

    public function test_signed_email_verification_marks_account_verified(): void
    {
        $user = User::create(['name' => 'Verify Me', 'email' => 'verify@example.test', 'password' => 'secure-password-123']);
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $this->actingAs($user)->get($url)
            ->assertRedirect(route('panel.dashboard'))
            ->assertSessionHas('status', 'Email berhasil diverifikasi.');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_invalid_signature_cannot_verify_email(): void
    {
        $user = User::create(['name' => 'Verify Me', 'email' => 'verify2@example.test', 'password' => 'secure-password-123']);

        $this->actingAs($user)
            ->get('http://account.zy4.test/verify-email/'.$user->id.'/'.sha1($user->email))
            ->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_notification_can_be_resent(): void
    {
        Notification::fake();
        $user = User::create(['name' => 'Resend', 'email' => 'resend@example.test', 'password' => 'secure-password-123']);

        $this->actingAs($user)
            ->post('http://account.zy4.test/email/verification-notification')
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_password_reset_link_is_sent_without_disclosing_account_existence(): void
    {
        Notification::fake();
        User::create(['name' => 'Reset Me', 'email' => 'reset@example.test', 'password' => 'old-password-123']);

        $message = 'Jika email terdaftar, instruksi reset password akan dikirim.';
        $this->post('http://account.zy4.test/forgot-password', ['email' => 'reset@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', $message);
        $this->post('http://account.zy4.test/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status', $message);

        Notification::assertSentTo(User::where('email', 'reset@example.test')->first(), ResetPassword::class);
    }

    public function test_customer_can_reset_password_with_valid_token(): void
    {
        $user = User::create(['name' => 'Reset Me', 'email' => 'reset2@example.test', 'password' => 'old-password-123']);
        $token = Password::createToken($user);

        $this->post('http://account.zy4.test/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect(route('panel.login'))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_invalid_password_reset_token_is_rejected(): void
    {
        $user = User::create(['name' => 'Reset Me', 'email' => 'reset3@example.test', 'password' => 'old-password-123']);

        $this->post('http://account.zy4.test/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_repeated_failed_login_attempts_are_throttled_per_email_and_ip(): void
    {
        $user = User::create(['name' => 'Throttle', 'email' => 'throttle@example.test', 'password' => 'correct-password-123']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('http://account.zy4.test/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('http://account.zy4.test/login', ['email' => $user->email, 'password' => 'correct-password-123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_customer_can_update_profile_name(): void
    {
        $user = User::create([
            'name' => 'Before Name',
            'email' => 'profile-name@example.test',
            'password' => 'secure-password-123',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/profile', [
                'name' => 'After Name',
                'email' => $user->email,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('After Name', $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_changing_profile_email_requires_new_verification(): void
    {
        Notification::fake();
        $user = User::create([
            'name' => 'Profile Email',
            'email' => 'profile-old@example.test',
            'password' => 'secure-password-123',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/profile', [
                'name' => $user->name,
                'email' => 'profile-new@example.test',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('profile-new@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
    }

    public function test_customer_can_change_password_only_with_current_password(): void
    {
        $user = User::create([
            'name' => 'Password Profile',
            'email' => 'profile-password@example.test',
            'password' => 'old-password-123',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertSessionHasErrors('current_password');

        $this->put('http://account.zy4.test/settings/password', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect()->assertSessionHas('password_status');

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_guest_is_redirected_to_login_before_opening_dashboard(): void
    {
        $this->get('http://account.zy4.test/dashboard')->assertRedirect(route('panel.login'));
    }
}
