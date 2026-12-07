<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            $table->foreignId('weighing_record_id')
                ->nullable()
                ->after('transport_transaction_id')
                ->constrained('weighing_records')
                ->nullOnDelete();
            $table->decimal('tare_weight', 15, 3)->nullable()->after('weighing_record_id');
            $table->decimal('gross_weight', 15, 3)->nullable()->after('tare_weight');
            $table->decimal('tariff_calculated_amount', 15, 2)->nullable()->after('net_weight');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('weighing_record_id');
            $table->dropColumn(['tare_weight', 'gross_weight', 'tariff_calculated_amount']);
        });
    }
};
