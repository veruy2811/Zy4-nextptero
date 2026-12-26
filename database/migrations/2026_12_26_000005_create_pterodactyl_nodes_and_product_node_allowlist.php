<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pterodactyl_nodes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pterodactyl_id')->unique();
            $table->string('name');
            $table->string('fqdn');
            $table->string('scheme', 8)->default('https');
            $table->unsignedBigInteger('location_id')->nullable()->index();
            $table->unsignedInteger('memory_mb')->default(0);
            $table->unsignedInteger('disk_mb')->default(0);
            $table->boolean('maintenance_mode')->default(false);
            $table->boolean('is_available')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['is_available', 'maintenance_mode']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->json('allowed_node_ids')->nullable()->after('feature_flags');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('allowed_node_ids');
        });
        Schema::dropIfExists('pterodactyl_nodes');
    }
};
