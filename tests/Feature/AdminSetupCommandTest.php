<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class AdminSetupCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_an_admin_without_a_default_password(): void
    {
        $this->artisan('zy4:admin:create')
            ->expectsQuestion('Nama admin', 'Store Owner')
            ->expectsQuestion('Email admin', 'owner@example.test')
            ->expectsQuestion('Password admin (minimal 12 karakter)', 'a-unique-long-password')
            ->expectsQuestion('Ulangi password admin', 'a-unique-long-password')
            ->expectsOutputToContain('Administrator owner@example.test berhasil dibuat.')
            ->assertExitCode(0);

        $user = User::where('email', 'owner@example.test')->firstOrFail();

        $this->assertTrue($user->is_admin);
        $this->assertNotSame('a-unique-long-password', $user->password);
    }

    public function test_existing_customer_is_not_promoted_without_explicit_confirmation(): void
    {
        $user = User::create([
            'name' => 'Customer',
            'email' => 'customer@example.test',
            'password' => 'secure-password-123',
        ]);

        $this->artisan('zy4:admin:create')
            ->expectsQuestion('Nama admin', 'Customer')
            ->expectsQuestion('Email admin', 'customer@example.test')
            ->expectsConfirmation('Akun customer@example.test sudah ada. Jadikan administrator?', 'no')
            ->expectsOutputToContain('Tidak ada perubahan.')
            ->assertExitCode(0);

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_existing_admin_is_left_unchanged(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'secure-password-123',
        ])->forceFill(['is_admin' => true])->save();

        $this->artisan('zy4:admin:create')
            ->expectsQuestion('Nama admin', 'Admin')
            ->expectsQuestion('Email admin', 'admin@example.test')
            ->expectsOutputToContain('sudah menjadi administrator.')
            ->assertExitCode(0);

        $this->assertSame(1, User::where('is_admin', true)->count());
    }
}
