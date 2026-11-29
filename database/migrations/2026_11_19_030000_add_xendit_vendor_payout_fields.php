<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('xendit_account_holder_name')->nullable();
            $table->text('xendit_account_number')->nullable();
            $table->string('xendit_routing_type_1', 32)->nullable();
            $table->string('xendit_routing_value_1', 255)->nullable();
        });

        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->string('payment_provider', 20)->default('manual')->index();
            $table->string('provider_reference', 120)->nullable()->unique();
            $table->string('provider_idempotency_key', 100)->nullable()->unique();
            $table->string('provider_status', 64)->nullable();
            $table->string('provider_failure_code', 100)->nullable();
            $table->string('provider_source_of_fund', 40)->nullable();
            $table->string('provider_purpose_code', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->dropUnique(['provider_reference']);
            $table->dropUnique(['provider_idempotency_key']);
            $table->dropIndex(['payment_provider']);
            $table->dropColumn([
                'payment_provider',
                'provider_reference',
                'provider_idempotency_key',
                'provider_status',
                'provider_failure_code',
                'provider_source_of_fund',
                'provider_purpose_code',
            ]);
        });

        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropColumn([
                'xendit_account_holder_name',
                'xendit_account_number',
                'xendit_routing_type_1',
                'xendit_routing_value_1',
            ]);
        });
    }
};
