<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\Decimal;
use Trysac\UblInvoiceValidator\Text;

/**
 * Property tests with a fixed seed.
 *
 * @internal
 */
final class TextPropertiesTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function centPairs(): iterable
    {
        $seed = 12345;
        for ($i = 0; $i < 100; ++$i) {
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
            $a = ($seed % 20000001) - 10000000;
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
            $b = ($seed % 20000001) - 10000000;

            yield 'pair ' . $i => [$a, $b];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        $alphabet = ['a', 'é', '€', 'Z', '1'];
        $seed = 99;
        for ($i = 0; $i < 60; ++$i) {
            $text = '';
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
            $length = $seed % 400;
            for ($j = 0; $j < $length; ++$j) {
                $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                $text .= $alphabet[$seed % 5];
            }

            yield 'text ' . $i => [$text];
        }
    }

    #[DataProvider('centPairs')]
    public function testDecimalMatchesIntegerCents(int $a, int $b): void
    {
        $sum = Decimal::parse(self::money($a))->add(Decimal::parse(self::money($b)));
        self::assertSame(self::money($a + $b), $sum->toString());
        self::assertSame(self::money($a - $b), Decimal::parse(self::money($a))->sub(Decimal::parse(self::money($b)))->toString());
        self::assertSame($a <=> $b, Decimal::parse(self::money($a))->compare(Decimal::parse(self::money($b))));
    }

    #[DataProvider('texts')]
    public function testExcerptIsAValidPrefixWithinTheLimit(string $text): void
    {
        $cut = Text::excerpt($text);
        self::assertLessThanOrEqual(200, strlen($cut));
        self::assertSame(1, preg_match('//u', $cut));
        self::assertTrue('' === $cut || str_starts_with($text, $cut));
    }

    private static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
