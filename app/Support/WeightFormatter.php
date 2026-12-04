<?php

namespace App\Support;

class WeightFormatter
{
    public static function format(int|float|string $weight): string
    {
        $value = (string) $weight;

        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,3}))?$/', $value, $matches)) {
            $formatted = number_format((float) $weight, 3, ',', '.');
            [$integer, $fraction] = explode(',', $formatted, 2);
            $fraction = rtrim($fraction, '0');

            return $fraction === '' ? $integer : $integer.','.$fraction;
        }

        $integer = ltrim($matches[2], '0') ?: '0';
        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer);
        $fraction = rtrim($matches[3] ?? '', '0');

        return ($matches[1] === '-' ? '-' : '')
            .$integer
            .($fraction === '' ? '' : ','.$fraction);
    }
}
