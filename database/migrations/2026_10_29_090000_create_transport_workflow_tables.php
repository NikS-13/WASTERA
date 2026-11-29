<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_transactions')) {
            Schema::create('transport_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_number', 40)->unique();
            $table->dateTime('scheduled_at')->index();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('waste_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->constrained('locations')->restrictOnDelete();
            $table->decimal('document_tonnage', 14, 3)->nullable();
            $table->string('status', 32)->default('scheduled')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'scheduled_at']);
            $table->index(['waste_type_id', 'status', 'scheduled_at']);
            });
        }

        if (! Schema::hasTable('weighing_records')) {
            Schema::create('weighing_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->decimal('gross_weight', 14, 3);
            $table->decimal('tare_weight', 14, 3);
            $table->decimal('net_weight', 14, 3);
            $table->dateTime('weighed_at');
            $table->string('ticket_reference', 100)->nullable()->unique();
            $table->string('evidence_path', 512);
            $table->foreignId('weighed_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('current')->index();
            $table->timestamps();
            $table->unique(['transport_transaction_id', 'version']);
            $table->index(['transport_transaction_id', 'status']);
            });
        }

        if (! Schema::hasTable('transport_documents')) {
            Schema::create('transport_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 100);
            $table->string('original_name', 255);
            $table->string('storage_path', 512)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->string('verification_status', 16)->default('pending')->index();
            $table->text('verification_note')->nullable();
            $table->timestamps();
            $table->index(['transport_transaction_id', 'verification_status'], 'transport_docs_txn_ver_status_idx');
            $table->index(['transport_transaction_id', 'document_type', 'id'], 'transport_docs_txn_type_id_idx');
            });
        }

        Schema::whenTableDoesntHaveIndex(
            'transport_documents',
            ['transport_transaction_id', 'verification_status'],
            fn (Blueprint $table) => $table->index(
                ['transport_transaction_id', 'verification_status'],
                'transport_docs_txn_ver_status_idx',
            ),
        );
        Schema::whenTableDoesntHaveIndex(
            'transport_documents',
            ['transport_transaction_id', 'document_type', 'id'],
            fn (Blueprint $table) => $table->index(
                ['transport_transaction_id', 'document_type', 'id'],
                'transport_docs_txn_type_id_idx',
            ),
        );

        if (! Schema::hasTable('approvals')) {
            Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('weighing_record_id')->constrained()->restrictOnDelete();
            $table->string('decision', 24)->index();
            $table->decimal('actual_tonnage', 14, 3);
            $table->decimal('document_tonnage', 14, 3)->nullable();
            $table->decimal('tonnage_difference', 14, 3)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['transport_transaction_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('weighing_correction_requests')) {
            Schema::create('weighing_correction_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('weighing_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->text('request_reason');
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
            $table->index(
                ['transport_transaction_id', 'status'],
                'weigh_corr_txn_status_idx',
            );
            });
        }
        Schema::whenTableDoesntHaveIndex(
            'weighing_correction_requests',
            ['transport_transaction_id', 'status'],
            fn (Blueprint $table) => $table->index(
                ['transport_transaction_id', 'status'],
                'weigh_corr_txn_status_idx',
            ),
        );

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_transaction_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number', 100)->nullable()->unique();
            $table->date('invoice_date')->nullable();
            $table->decimal('service_cost', 15, 2)->nullable();
            $table->decimal('billed_amount', 15, 2)->nullable();
            $table->string('payment_status', 16)->default('unrecorded')->index();
            $table->string('payment_reference', 120)->nullable();
            $table->date('paid_at')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['transport_transaction_id', 'payment_status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('weighing_correction_requests');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('transport_documents');
        Schema::dropIfExists('weighing_records');
        Schema::dropIfExists('transport_transactions');
    }
};
