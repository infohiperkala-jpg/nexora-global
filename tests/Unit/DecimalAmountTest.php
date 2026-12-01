<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DecimalAmount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DecimalAmountTest extends TestCase
{
    public function test_decimal_operations_preserve_nine_fractional_digits_without_float_math(): void
    {
        $this->assertSame('49.975000000', DecimalAmount::multiply('19.990000', '2.500'));
        $this->assertSame('100.000000001', DecimalAmount::add('99.999999999', '0.000000002'));
        $this->assertSame(0, DecimalAmount::compare('001.2300', '1.23'));
        $this->assertSame(-1, DecimalAmount::compare('1.229999999', '1.23'));
    }

    public function test_decimal_parser_rejects_excess_precision_and_negative_values(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DecimalAmount::normalize('-1.00');
    }

    public function test_decimal_parser_rejects_more_than_nine_fractional_digits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DecimalAmount::normalize('1.0000000001');
    }
}
