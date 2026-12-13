<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /**
     * @dataProvider amounts
     */
    public function test_to_minor_and_back(string $amount, int $minor, string $formatted)
    {
        $this->assertSame($minor, Money::toMinor($amount));
        $this->assertSame($formatted, Money::format($minor));
    }

    public function amounts()
    {
        return [
            'whole number' => ['10', 1000, '10.00'],
            'one decimal' => ['10.5', 1050, '10.50'],
            'two decimals' => ['10.05', 1005, '10.05'],
            'cents only' => ['0.01', 1, '0.01'],
            'float trap' => ['0.29', 29, '0.29'], // (int) (0.29 * 100) is 28 with floats
        ];
    }

    public function test_format_negative_balance()
    {
        $this->assertSame('-0.50', Money::format(-50));
    }
}
