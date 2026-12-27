<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Illuminate\\Support\\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topup_requests', function (Blueprint $table): void {
            $table->string('public_id', 32)->nullable()->unique()->after('id');
        });

        DB::table('topup_requests')->select('id')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('topup_requests')->where('id', $row->id)->update([
                    'public_id' => Str::lower(Str::random(32)),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('topup_requests', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
        });
    }
};
