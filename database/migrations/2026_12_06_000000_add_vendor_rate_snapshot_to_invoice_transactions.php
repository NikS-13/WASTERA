<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            if (! Schema::hasColumn('vendor_invoice_transactions', 'vendor_rate_id')) {
                $table->foreignId('vendor_rate_id')
                    ->nullable()
                    ->after('billed_amount')
                    ->constrained('vendor_rates')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            if (Schema::hasColumn('vendor_invoice_transactions', 'vendor_rate_id')) {
                $table->dropForeign(['vendor_rate_id']);
                $table->dropColumn('vendor_rate_id');
            }
        });
    }
};
