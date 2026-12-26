<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pterodactyl_eggs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pterodactyl_id')->unique();
            $table->unsignedBigInteger('nest_id')->index();
            $table->string('nest_name');
            $table->string('uuid', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('docker_image')->nullable();
            $table->text('startup')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['is_available', 'nest_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pterodactyl_eggs');
    }
};
