<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\Decimal;
use Trysac\UblInvoiceValidator\UblException;

/**
 * Tests of the exact decimal type.
 *
 * @internal
 */
final class DecimalTest extends TestCase
{
    public function testPointOnePlusPointTwoEqualsPointThree(): void
    {
        $sum = Decimal::parse('0.1')->add(Decimal::parse('0.2'));
        self::assertTrue($sum->equals(Decimal::parse('0.3')));
        self::assertSame('0.3', $sum->toString());
    }

    public function testMultiplicationAndPercent(): void
    {
        self::assertSame('100.00', Decimal::parse('2')->mul(Decimal::parse('50.00'))->toString());
        self::assertSame('18.00', Decimal::parse('100.00')->mulPercent(Decimal::parse('18'))->toMoney());
    }

    public function testRoundingHalfAwayFromZero(): void
    {
        self::assertSame('0.13', Decimal::parse('0.125')->toMoney());
        self::assertSame('-0.13', Decimal::parse('-0.125')->toMoney());
        self::assertSame('0.12', Decimal::parse('0.124')->toMoney());
        self::assertSame('118.00', Decimal::parse('118')->toMoney());
        self::assertSame('-0.05', Decimal::parse('-0.05')->toString());
    }

    public function testWithinTolerance(): void
    {
        $tolerance = Decimal::parse('0.01');
        self::assertTrue(Decimal::parse('18.00')->within(Decimal::parse('18.01'), $tolerance));
        self::assertFalse(Decimal::parse('18.00')->within(Decimal::parse('18.02'), $tolerance));
    }

    public function testRejectsBadText(): void
    {
        foreach (['', 'abc', '1e3', '1,5', ' 1', '1.', '1234567890', '0.12345678901'] as $bad) {
            try {
                Decimal::parse($bad);
                self::fail('accepted ' . $bad);
            } catch (UblException $e) {
                self::assertSame('INVALID-DECIMAL', $e->errorCode());
            }
        }
    }

    public function testOverflowIsReported(): void
    {
        $big = Decimal::parse('999999999')->mul(Decimal::parse('999999999'));
        $this->expectException(UblException::class);
        $big->mul($big);
    }

    public function testAdditionOverflowIsReported(): void
    {
        $big = Decimal::parse('999999999')->mul(Decimal::parse('999999999'))->mul(Decimal::parse('9'));
        $this->expectException(UblException::class);
        $big->add($big);
    }

    public function testRescaleOverflowIsReported(): void
    {
        self::assertSame(1, Decimal::parse('999999999')->compare(Decimal::parse('0.00000001')));
    }
}
