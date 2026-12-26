<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_orders', function (Blueprint $table): void {
            $table->json('product_snapshot')->nullable()->after('metadata');
        });
    }

    public function down(): void
    {
        Schema::table('hosting_orders', function (Blueprint $table): void {
            $table->dropColumn('product_snapshot');
        });
    }
};
