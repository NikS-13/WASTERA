<?php

namespace App\Support;

use OverflowException;
use UnexpectedValueException;

class VendorRateCalculator
{
    public function calculateCents(string $netWeightKg, string $ratePerTon): int
    {
        $netWeightMilliKg = $this->toScaledInteger($netWeightKg, 3);
        $rateCentsPerTon = $this->toScaledInteger($ratePerTon, 2);

        if ($netWeightMilliKg === 0 || $rateCentsPerTon === 0) {
            return 0;
        }

        $denominator = 1_000_000;
        $roundingAdjustment = intdiv($denominator, 2);

        if ($netWeightMilliKg > intdiv(PHP_INT_MAX - $roundingAdjustment, $rateCentsPerTon)) {
            throw new OverflowException('Nilai hasil perhitungan tarif terlalu besar.');
        }

        return intdiv(
            $netWeightMilliKg * $rateCentsPerTon + $roundingAdjustment,
            $denominator,
        );
    }

    private function toScaledInteger(string $value, int $scale): int
    {
        $normalized = str_replace(',', '.', trim($value));

        if (preg_match('/^(\d+)(?:\.(\d{1,'.$scale.'}))?$/', $normalized, $matches) !== 1) {
            throw new UnexpectedValueException('Nilai berat atau tarif tidak valid.');
        }

        $whole = $matches[1];
        $fraction = str_pad($matches[2] ?? '', $scale, '0');

        if (\strlen($whole) > 15) {
            throw new OverflowException('Nilai berat atau tarif terlalu besar.');
        }

        return (int) $whole * 10 ** $scale + (int) $fraction;
    }
}
