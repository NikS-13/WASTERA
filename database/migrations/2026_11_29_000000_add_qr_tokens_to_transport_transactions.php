<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->string('qr_token', 64)->nullable()->unique();
        });

        DB::table('transport_transactions')
            ->whereNull('qr_token')
            ->orderBy('id')
            ->chunkById(100, function ($transactions): void {
                foreach ($transactions as $transaction) {
                    DB::table('transport_transactions')
                        ->where('id', $transaction->id)
                        ->update(['qr_token' => bin2hex(random_bytes(32))]);
                }
            });

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->string('qr_token', 64)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('transport_transactions')->whereNotNull('qr_token')->exists()) {
            throw new RuntimeException('QR tokens exist. Preserve them with a forward migration instead of rolling back.');
        }

        Schema::table('transport_transactions', function (Blueprint $table): void {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
