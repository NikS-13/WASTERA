<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_invoice_reminder_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('days_before_due')->default(3);
            $table->boolean('remind_on_due_date')->default(true);
            $table->unsignedTinyInteger('overdue_interval_days')->default(7);
            $table->timestamps();
        });

        DB::table('vendor_invoice_reminder_settings')->insert([
            'id' => 1,
            'days_before_due' => 3,
            'remind_on_due_date' => true,
            'overdue_interval_days' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('vendor_invoice_reminder_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_invoice_id')->constrained()->restrictOnDelete();
            $table->string('reminder_key', 40);
            $table->date('reminder_date');
            $table->timestamp('notified_at');
            $table->unique(['vendor_invoice_id', 'reminder_key'], 'vendor_invoice_reminder_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_invoice_reminder_deliveries');
        Schema::dropIfExists('vendor_invoice_reminder_settings');
    }
};
