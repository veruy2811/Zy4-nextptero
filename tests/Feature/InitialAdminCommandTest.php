<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_installer_command_creates_first_admin_interactively(): void
    {
        $this->artisan('zy4:admin:create --ensure')
            ->expectsQuestion('Nama admin', 'ZY4 Owner')
            ->expectsQuestion('Email admin', 'owner@example.test')
            ->expectsQuestion('Password admin (minimal 12 karakter)', 'StrongPassword123!')
            ->expectsQuestion('Ulangi password admin', 'StrongPassword123!')
            ->expectsOutputToContain('Administrator owner@example.test berhasil dibuat.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue((bool) $admin->is_admin);
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_installer_ensure_mode_does_not_create_duplicate_admin(): void
    {
        $admin = User::create([
            'name' => 'Existing Admin',
            'email' => 'existing-admin@example.test',
            'password' => 'password',
        ]);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        $this->artisan('zy4:admin:create --ensure')
            ->expectsOutput('Admin ZY4 sudah tersedia; tidak ada akun baru yang dibuat.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
    }
}
