<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImlNumberRegistry
{
    public function nextSuggestion(): ?string
    {
        $lastReservedNumber = (int) (DB::table('iml_number_reservations')->max('iml_number') ?? 0);
        $lastScheduledNumber = (int) ($this->latestScheduledImlNumber() ?? 0);
        $nextNumber = max($lastReservedNumber, $lastScheduledNumber) + 1;

        if ($nextNumber > 99999999) {
            return null;
        }

        return str_pad((string) $nextNumber, 8, '0', STR_PAD_LEFT);
    }

    public function isReserved(string $imlNumber): bool
    {
        return DB::table('iml_number_reservations')
            ->where('iml_number', $imlNumber)
            ->exists()
            || DB::table('transport_transactions')
                ->where('iml_number', $imlNumber)
                ->exists();
    }

    public function reserve(string $imlNumber, int $transactionId): void
    {
        try {
            DB::table('iml_number_reservations')->insert([
                'iml_number' => $imlNumber,
                'first_transaction_id' => $transactionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (! $this->isReserved($imlNumber)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'iml_number' => 'Nomor IML sudah digunakan.',
            ]);
        }
    }

    private function latestScheduledImlNumber(): ?string
    {
        $query = DB::table('transport_transactions')->whereNotNull('iml_number');

        if (DB::connection()->getDriverName() === 'sqlite') {
            $query->whereRaw("iml_number GLOB '[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]'");
        } else {
            $query->whereRaw("iml_number REGEXP '^[0-9]{8}$'");
        }

        $number = $query->max('iml_number');

        return \is_string($number) ? $number : null;
    }
}
