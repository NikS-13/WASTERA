<?php

namespace Tests\Unit;

use App\Support\WeightFormatter;
use PHPUnit\Framework\TestCase;

class WeightFormatterTest extends TestCase
{
    public function test_it_formats_kilograms_without_making_thousands_look_like_millions(): void
    {
        $this->assertSame('1.000', WeightFormatter::format('1000'));
        $this->assertSame('5.000', WeightFormatter::format('5000'));
        $this->assertSame('4.000', WeightFormatter::format('4000'));
        $this->assertSame('10.000', WeightFormatter::format('10000'));
        $this->assertSame('1.000', WeightFormatter::format('1000.000'));
        $this->assertSame('5.000', WeightFormatter::format('5000.000'));
        $this->assertSame('4.000', WeightFormatter::format('4000.000'));
        $this->assertSame('1.000,5', WeightFormatter::format('1000.5'));
        $this->assertSame('1.000,125', WeightFormatter::format('1000.125'));
        $this->assertSame('0,5', WeightFormatter::format('0.500'));
    }
}
