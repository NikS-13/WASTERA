<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number', 100)->nullable()->unique();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->string('status', 32)->default('received')->index();
            $table->text('administrative_note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'due_date']);
        });

        Schema::create('vendor_invoice_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('legacy_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->decimal('service_cost', 15, 2)->nullable();
            $table->decimal('billed_amount', 15, 2)->nullable();
            $table->timestamps();
            $table->unique(['vendor_invoice_id', 'transport_transaction_id'], 'vendor_invoice_transaction_unique');
            $table->unique('legacy_invoice_id');
            $table->index('transport_transaction_id');
        });

        Schema::create('vendor_invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('status', 16)->default('processing')->index();
            $table->string('payment_reference', 120)->nullable();
            $table->date('paid_at')->nullable();
            $table->string('evidence_path', 512)->nullable()->unique();
            $table->string('original_name', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->text('administrative_note')->nullable();
            $table->timestamps();
            $table->index(['vendor_invoice_id', 'status']);
        });

        DB::table('invoices')
            ->join('transport_transactions', 'transport_transactions.id', '=', 'invoices.transport_transaction_id')
            ->select(['invoices.*', 'transport_transactions.vendor_id'])
            ->orderBy('invoices.id')
            ->chunkById(200, function ($legacyInvoices): void {
                foreach ($legacyInvoices as $legacyInvoice) {
                    $hasInvoiceDocument = $legacyInvoice->invoice_number !== null
                        || $legacyInvoice->invoice_date !== null;

                    $status = match ($legacyInvoice->payment_status) {
                        'paid' => 'paid',
                        'pending' => 'awaiting_payment',
                        'cancelled' => 'cancelled',
                        default => $hasInvoiceDocument ? 'received' : 'unrecorded',
                    };
                    $now = now();
                    $vendorInvoiceId = DB::table('vendor_invoices')->insertGetId([
                        'vendor_id' => $legacyInvoice->vendor_id,
                        'invoice_number' => $legacyInvoice->invoice_number,
                        'invoice_date' => $legacyInvoice->invoice_date,
                        'total_amount' => $legacyInvoice->billed_amount,
                        'status' => $status,
                        'recorded_by' => $legacyInvoice->recorded_by,
                        'created_at' => $legacyInvoice->created_at ?? $now,
                        'updated_at' => $legacyInvoice->updated_at ?? $now,
                    ]);

                    DB::table('vendor_invoice_transactions')->insert([
                        'vendor_invoice_id' => $vendorInvoiceId,
                        'transport_transaction_id' => $legacyInvoice->transport_transaction_id,
                        'legacy_invoice_id' => $legacyInvoice->id,
                        'service_cost' => $legacyInvoice->service_cost,
                        'billed_amount' => $legacyInvoice->billed_amount,
                        'created_at' => $legacyInvoice->created_at ?? $now,
                        'updated_at' => $legacyInvoice->updated_at ?? $now,
                    ]);

                    if ($legacyInvoice->payment_status === 'paid' && (float) $legacyInvoice->billed_amount > 0) {
                        DB::table('vendor_invoice_payments')->insert([
                            'vendor_invoice_id' => $vendorInvoiceId,
                            'amount' => $legacyInvoice->billed_amount,
                            'status' => 'paid',
                            'payment_reference' => $legacyInvoice->payment_reference,
                            'paid_at' => $legacyInvoice->paid_at,
                            'recorded_by' => $legacyInvoice->recorded_by,
                            'created_at' => $legacyInvoice->updated_at ?? $now,
                            'updated_at' => $legacyInvoice->updated_at ?? $now,
                        ]);
                    }
                }
            }, 'invoices.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_invoice_payments');
        Schema::dropIfExists('vendor_invoice_transactions');
        Schema::dropIfExists('vendor_invoices');
    }
};
