<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_view_and_mark_notification_as_read(): void
    {
        $user = User::create([
            'name' => 'Notification User',
            'email' => 'notification@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->notify(new AccountActivityNotification([
            'title' => 'Server siap',
            'message' => 'Server berhasil dibuat.',
            'url' => 'http://account.zy4.test/orders/1',
            'status' => 'success',
        ]));

        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->get('http://account.zy4.test/notifications')
            ->assertOk()
            ->assertSee('Server siap')
            ->assertSee('Server berhasil dibuat.');

        $this->actingAs($user)
            ->post('http://account.zy4.test/notifications/'.$notification->id.'/read')
            ->assertRedirect('http://account.zy4.test/orders/1');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_customer_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'notification-owner@example.test',
            'password' => 'password',
        ]);
        $owner->notify(new AccountActivityNotification(['title' => 'Private']));
        $notification = $owner->notifications()->firstOrFail();

        $other = User::create([
            'name' => 'Other',
            'email' => 'notification-other@example.test',
            'password' => 'password',
        ]);
        $other->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($other)
            ->post('http://account.zy4.test/notifications/'.$notification->id.'/read')
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_notification_cannot_redirect_to_a_host_sharing_the_account_domain_prefix(): void
    {
        $user = User::create([
            'name' => 'Redirect User',
            'email' => 'redirect-notification@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $maliciousUrl = 'http://account.zy4.test.evil.example/phishing';
        $user->notify(new AccountActivityNotification([
            'title' => 'Untrusted link',
            'message' => 'Open notification',
            'url' => $maliciousUrl,
        ]));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->from('http://account.zy4.test/notifications')
            ->post('http://account.zy4.test/notifications/'.$notification->id.'/read')
            ->assertRedirect('http://account.zy4.test/notifications');

    }


    public function test_notification_redirect_rejects_same_origin_url_with_userinfo(): void
    {
        $user = User::create([
            'name' => 'Userinfo Redirect User',
            'email' => 'userinfo-redirect@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->notify(new AccountActivityNotification([
            'title' => 'Userinfo link',
            'message' => 'Open notification',
            'url' => 'http://attacker@account.zy4.test/orders/1',
        ]));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->from('http://account.zy4.test/notifications')
            ->post('http://account.zy4.test/notifications/'.$notification->id.'/read')
            ->assertRedirect('http://account.zy4.test/notifications');
    }

}
