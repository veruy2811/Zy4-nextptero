<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(): User
    {
        $user = User::create([
            'name' => 'Profile User',
            'email' => 'profile@example.test',
            'password' => 'correct-password-123',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    public function test_customer_can_update_name_without_reauthenticating(): void
    {
        $user = $this->verifiedUser();

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/profile', [
                'name' => 'Updated Name',
                'email' => $user->email,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Profil berhasil diperbarui.');

        $this->assertSame('Updated Name', $user->fresh()->name);
    }

    public function test_customer_must_confirm_current_password_before_changing_email(): void
    {
        $user = $this->verifiedUser();

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/profile', [
                'name' => $user->name,
                'email' => 'new-profile@example.test',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('profile@example.test', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_customer_can_change_email_after_confirming_current_password(): void
    {
        Notification::fake();
        $user = $this->verifiedUser();

        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/profile', [
                'name' => $user->name,
                'email' => 'new-profile@example.test',
                'current_password' => 'correct-password-123',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('new-profile@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
