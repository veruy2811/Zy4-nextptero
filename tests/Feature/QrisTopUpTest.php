<?php

namespace Tests\\Feature;

use App\\Models\\AdminAuditLog;
use App\\Models\\Setting;
use App\\Models\\TopUpRequest;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Http\\UploadedFile;
use Illuminate\\Support\\Facades\\Storage;
use Tests\\TestCase;

class QrisTopUpTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(string $email, bool $admin = false): User
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'password',
        ]);
        $user->forceFill(['email_verified_at' => now(), 'is_admin' => $admin])->save();

        return $user;
    }

    private function image(string $name = 'proof.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8ZkAAAAASUVORK5CYII='),
        );
    }

    private function configureQris(): void
    {
        Storage::fake('local');
        $path = $this->image('owner-qris.png')->store('qris', 'local');
        Setting::put('qris_image_path', $path);
        Setting::put('qris_owner_name', 'ZY4 Store');
        Setting::put('qris_instructions', 'Bayar sesuai nominal.');
    }

    public function test_customer_can_submit_topup_and_only_owner_can_view_proof(): void
    {
        $this->configureQris();
        $customer = $this->verifiedUser('customer@example.test');
        $other = $this->verifiedUser('other@example.test');
        $admin = $this->verifiedUser('topup-admin@example.test', true);

        $this->actingAs($customer)->post('http://account.zy4.test/wallet/topups', [
            'amount' => 25000,
            'proof' => $this->image(),
        ])->assertRedirect();

        $topup = TopUpRequest::firstOrFail();
        $this->assertSame('pending', $topup->status);
        $this->assertSame(25000, $topup->amount);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $topup->public_id);
        $this->assertNotSame((string) $topup->id, $topup->public_id);
        Storage::disk('local')->assertExists($topup->proof_path);
        $this->assertDatabaseMissing('wallets', ['user_id' => $customer->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id, 'type' => \\App\\Notifications\\AccountActivityNotification::class]);

        $this->actingAs($customer)->get('http://account.zy4.test/wallet/topups/'.$topup->public_id.'/proof')
            ->assertOk();
        $this->actingAs($other)->get('http://account.zy4.test/wallet/topups/'.$topup->public_id.'/proof')
            ->assertNotFound();
    }

    public function test_customer_cannot_submit_topup_until_admin_configures_qris(): void
    {
        Storage::fake('local');
        $customer = $this->verifiedUser('no-qris@example.test');

        $this->actingAs($customer)->post('http://account.zy4.test/wallet/topups', [
            'amount' => 25000,
            'proof' => $this->image(),
        ])->assertStatus(503);

        $this->assertDatabaseCount('topup_requests', 0);
    }

    public function test_admin_can_configure_qris_and_customer_can_view_private_qris_image(): void
    {
        Storage::fake('local');
        $admin = $this->verifiedUser('qris-admin@example.test', true);

        $this->actingAs($admin)->put('http://account.zy4.test/admin/topups/settings', [
            'qris_owner_name' => 'ZY4 Store',
            'qris_instructions' => 'Scan lalu bayar.',
            'qris_image' => $this->image('qris.png'),
        ])->assertRedirect();

        $path = Setting::value('qris_image_path');
        $this->assertNotEmpty($path);
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'qris.settings.updated']);

        $customer = $this->verifiedUser('qris-customer@example.test');
        $this->actingAs($customer)->get('http://account.zy4.test/wallet/qris')->assertOk();
    }

    public function test_admin_approval_credits_wallet_once_and_is_audited(): void
    {
        Storage::fake('local');
        $customer = $this->verifiedUser('paid-customer@example.test');
        $admin = $this->verifiedUser('review-admin@example.test', true);
        $path = $this->image()->store('topups', 'local');
        $topup = TopUpRequest::create([
            'user_id' => $customer->id,
            'amount' => 65000,
            'status' => 'pending',
            'proof_path' => $path,
        ]);

        $url = 'http://account.zy4.test/admin/topups/'.$topup->public_id.'/approve';
        $this->actingAs($admin)->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();

        $this->assertDatabaseHas('topup_requests', ['id' => $topup->id, 'status' => 'approved']);
        $this->assertDatabaseHas('wallets', ['user_id' => $customer->id, 'balance' => 65000]);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame(1, AdminAuditLog::where('action', 'topup.approved')->count());
    }

    public function test_admin_rejection_requires_reason_and_does_not_credit_wallet(): void
    {
        Storage::fake('local');
        $customer = $this->verifiedUser('reject-customer@example.test');
        $admin = $this->verifiedUser('reject-admin@example.test', true);
        $path = $this->image()->store('topups', 'local');
        $topup = TopUpRequest::create([
            'user_id' => $customer->id,
            'amount' => 45000,
            'status' => 'pending',
            'proof_path' => $path,
        ]);
        $url = 'http://account.zy4.test/admin/topups/'.$topup->public_id.'/reject';

        $this->actingAs($admin)->post($url, ['admin_note' => ''])->assertSessionHasErrors('admin_note');
        $this->post($url, ['admin_note' => 'Nominal transfer tidak sesuai.'])->assertRedirect();

        $this->assertDatabaseHas('topup_requests', [
            'id' => $topup->id,
            'status' => 'rejected',
            'admin_note' => 'Nominal transfer tidak sesuai.',
        ]);
        $this->assertDatabaseMissing('wallets', ['user_id' => $customer->id]);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'topup.rejected']);
    }

    public function test_non_admin_cannot_review_topups_or_change_qris_settings(): void
    {
        Storage::fake('local');
        $customer = $this->verifiedUser('ordinary@example.test');
        $path = $this->image()->store('topups', 'local');
        $topup = TopUpRequest::create([
            'user_id' => $customer->id,
            'amount' => 10000,
            'status' => 'pending',
            'proof_path' => $path,
        ]);

        $this->actingAs($customer)
            ->post('http://account.zy4.test/admin/topups/'.$topup->public_id.'/approve')
            ->assertForbidden();
        $this->put('http://account.zy4.test/admin/topups/settings', [
            'qris_owner_name' => 'Hacker',
        ])->assertForbidden();

        $this->assertDatabaseHas('topup_requests', ['id' => $topup->id, 'status' => 'pending']);
    }
}
