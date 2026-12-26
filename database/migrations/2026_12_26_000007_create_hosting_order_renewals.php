<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosting_order_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hosting_order_id')->constrained('hosting_orders')->cascadeOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->unsignedBigInteger('amount');
            $table->timestamp('previous_expires_at');
            $table->timestamp('new_expires_at');
            $table->string('status', 20)->default('processing')->index();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->index(['hosting_order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosting_order_renewals');
    }
};
