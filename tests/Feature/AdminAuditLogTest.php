<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_product_creation_writes_a_safe_audit_record(): void
    {
        $admin = User::create([
            'name' => 'Audit Admin',
            'email' => 'audit-admin@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->post('http://panel.zy4.test/admin/products', [
            'name' => 'Audit Package',
            'slug' => 'audit-package',
            'description' => 'Test product',
            'price' => 12000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 10240,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 1,
            'database_limit' => 1,
            'allocation_limit' => 1,
            'environment_json' => '{"TOKEN":"must-not-be-logged"}',
            'feature_flags_json' => '{"backups":true}',
            'sort_order' => 0,
            'is_active' => '1',
        ])->assertRedirect();

        $log = AdminAuditLog::query()->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('product.created', $log->action);
        $this->assertSame('Audit Package', $log->metadata['name']);
        $this->assertArrayNotHasKey('environment', $log->metadata);
        $this->assertStringNotContainsString('must-not-be-logged', json_encode($log->metadata));
    }
}
