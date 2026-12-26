<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_storefront_branding_and_registration_setting(): void
    {
        $admin = User::create([
            'name' => 'Settings Admin',
            'email' => 'settings-admin@example.test',
            'password' => 'password',
        ]);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        $this->actingAs($admin)
            ->put('http://account.zy4.test/admin/settings/general', [
                'store_name' => 'ZY4 Cloud',
                'store_tagline' => 'Cloud for your next big thing.',
                'support_email' => 'help@zy4.example',
                'support_url' => 'https://support.zy4.example',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('ZY4 Cloud', Setting::value('store_name'));
        $this->assertSame('Cloud for your next big thing.', Setting::value('store_tagline'));
        $this->assertSame('0', Setting::value('registration_enabled'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.general.updated']);
    }

    public function test_disabled_registration_blocks_both_form_and_submission(): void
    {
        Setting::put('registration_enabled', '0');

        $this->get('http://account.zy4.test/register')->assertNotFound();
        $this->post('http://account.zy4.test/register', [
            'name' => 'Blocked User',
            'email' => 'blocked@example.test',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);
    }

    public function test_public_landing_uses_admin_configured_storefront_branding(): void
    {
        Setting::put('store_name', 'ZY4 Cloud');
        Setting::put('store_tagline', 'Hosting built for builders.');

        $this->get('http://zy4next.test/')
            ->assertOk()
            ->assertSee('ZY4 Cloud')
            ->assertSee('Hosting built for builders.');
    }
}
