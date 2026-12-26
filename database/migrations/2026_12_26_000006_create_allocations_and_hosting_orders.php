<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pterodactyl_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pterodactyl_id')->unique();
            $table->unsignedBigInteger('node_pterodactyl_id')->index();
            $table->string('ip', 64);
            $table->string('alias')->nullable();
            $table->unsignedInteger('port');
            $table->boolean('is_assigned')->default(false);
            $table->boolean('is_available')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['node_pterodactyl_id', 'is_available', 'is_assigned'], 'ptero_alloc_node_state_idx');
        });

        Schema::create('hosting_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('allocation_id')->nullable()->unique();
            $table->unsignedBigInteger('pterodactyl_server_id')->nullable()->unique();
            $table->string('server_identifier', 64)->nullable()->unique();
            $table->string('server_name', 191);
            $table->unsignedBigInteger('amount');
            $table->string('billing_period', 24);
            $table->string('status', 24)->default('provisioning')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->text('provisioning_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosting_orders');
        Schema::dropIfExists('pterodactyl_allocations');
    }
};
