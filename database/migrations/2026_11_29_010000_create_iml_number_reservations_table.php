<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iml_number_reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('iml_number', 8)->unique();
            $table->unsignedBigInteger('first_transaction_id')->nullable()->index();
            $table->timestamps();
        });

        foreach (DB::table('transport_transactions')
            ->whereNotNull('iml_number')
            ->orderBy('id')
            ->select(['id', 'iml_number'])
            ->cursor() as $transaction) {
            if (preg_match('/\A[0-9]{8}\z/', (string) $transaction->iml_number) !== 1) {
                continue;
            }

            DB::table('iml_number_reservations')->insertOrIgnore([
                'iml_number' => $transaction->iml_number,
                'first_transaction_id' => $transaction->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('iml_number_reservations')->exists()) {
            throw new RuntimeException('Used IML numbers exist. Preserve them with a forward migration instead of rolling back.');
        }

        Schema::dropIfExists('iml_number_reservations');
    }
};
