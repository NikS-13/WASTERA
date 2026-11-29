<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('evidence_version')->default(1)->after('original_name');
            $table->char('evidence_sha256', 64)->nullable()->after('evidence_version');
        });

        DB::table('vendor_invoice_payments')
            ->whereNotNull('evidence_path')
            ->update(['evidence_version' => 1]);
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->dropColumn(['evidence_version', 'evidence_sha256']);
        });
    }
};
