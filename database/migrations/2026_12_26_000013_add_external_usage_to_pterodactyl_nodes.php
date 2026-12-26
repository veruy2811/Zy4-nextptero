<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pterodactyl_nodes', function (Blueprint $table): void {
            $table->unsignedInteger('external_used_memory_mb')->default(0)->after('disk_mb');
            $table->unsignedInteger('external_used_disk_mb')->default(0)->after('external_used_memory_mb');
            $table->timestamp('external_usage_synced_at')->nullable()->after('external_used_disk_mb');
        });
    }

    public function down(): void
    {
        Schema::table('pterodactyl_nodes', function (Blueprint $table): void {
            $table->dropColumn(['external_used_memory_mb', 'external_used_disk_mb', 'external_usage_synced_at']);
        });
    }
};
