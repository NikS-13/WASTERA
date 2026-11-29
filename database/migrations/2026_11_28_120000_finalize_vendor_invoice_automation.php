<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_invoices', function (Blueprint $table): void {
            $table->string('source', 16)->default('manual')->index()->after('status');
            $table->timestamp('prepared_at')->nullable()->after('source');
            $table->string('vendor_confirmation_status', 24)->default('pending')->index()->after('prepared_at');
            $table->timestamp('vendor_confirmed_at')->nullable()->after('vendor_confirmation_status');
            $table->foreignId('vendor_confirmed_by')->nullable()->after('vendor_confirmed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            $table->decimal('tariff_rate', 15, 2)->nullable()->after('service_cost');
            $table->date('tariff_effective_from')->nullable()->after('tariff_rate');
            $table->decimal('net_weight', 15, 3)->nullable()->after('billed_amount');
        });

        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->string('approval_status', 24)->default('approved')->index()->after('payment_provider');
            $table->timestamp('approved_at')->nullable()->after('approval_status');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approved_at']);
        });

        Schema::table('vendor_invoice_transactions', function (Blueprint $table): void {
            $table->dropColumn(['tariff_rate', 'tariff_effective_from', 'net_weight']);
        });

        Schema::table('vendor_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vendor_confirmed_by');
            $table->dropColumn([
                'source',
                'prepared_at',
                'vendor_confirmation_status',
                'vendor_confirmed_at',
            ]);
        });
    }
};
