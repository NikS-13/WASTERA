<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('account_holder_name');
            $table->text('account_number')->nullable();
            $table->string('bank_code', 32)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index(['vendor_id', 'is_active']);
        });

        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->foreignId('vendor_bank_account_id')
                ->nullable()
                ->after('vendor_invoice_id')
                ->constrained()
                ->restrictOnDelete();
        });

        $legacyAccountIds = [];

        DB::table('vendors')
            ->whereNotNull('xendit_account_number')
            ->where('xendit_account_number', '!=', '')
            ->orderBy('id')
            ->get([
                'id',
                'xendit_account_holder_name',
                'xendit_account_number',
                'xendit_routing_value_1',
                'created_at',
                'updated_at',
            ])
            ->each(function (object $vendor) use (&$legacyAccountIds): void {
                $legacyAccountIds[$vendor->id] = DB::table('vendor_bank_accounts')->insertGetId([
                    'vendor_id' => $vendor->id,
                    'account_holder_name' => $vendor->xendit_account_holder_name ?: 'Pemilik rekening belum dicatat',
                    'account_number' => $vendor->xendit_account_number,
                    'bank_code' => $vendor->xendit_routing_value_1,
                    'is_active' => true,
                    'created_at' => $vendor->created_at ?? now(),
                    'updated_at' => $vendor->updated_at ?? now(),
                ]);
            });

        foreach ($legacyAccountIds as $vendorId => $bankAccountId) {
            $invoiceIds = DB::table('vendor_invoices')
                ->where('vendor_id', $vendorId)
                ->pluck('id');

            DB::table('vendor_invoice_payments')
                ->whereIn('vendor_invoice_id', $invoiceIds)
                ->where('payment_provider', 'xendit')
                ->whereNull('vendor_bank_account_id')
                ->update(['vendor_bank_account_id' => $bankAccountId]);
        }
    }

    public function down(): void
    {
        Schema::table('vendor_invoice_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vendor_bank_account_id');
        });

        Schema::dropIfExists('vendor_bank_accounts');
    }
};
