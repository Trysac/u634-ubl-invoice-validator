<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Exact decimal number stored as a scaled integer; floats are never used.
 */
final readonly class Decimal
{
    private const LIMIT = 9.0e18;

    private function __construct(private int $unscaled, private int $scale) {}

    /**
     * Parses a plain decimal such as 118.00 or -0.5 with at most 9 digits.
     *
     * @param string $text the decimal text
     *
     * @throws UblException when the text is not a supported decimal
     */
    public static function parse(string $text): self
    {
        if (1 !== preg_match('/^(-?)([0-9]+)(?:[.]([0-9]+))?$/D', $text, $m)) {
            throw new UblException('INVALID-DECIMAL', 'not a decimal number: ' . Text::excerpt($text, 50));
        }
        $fraction = $m[3] ?? '';
        if (strlen($m[2] . $fraction) > 9) {
            throw new UblException('INVALID-DECIMAL', 'decimal has more than 9 digits: ' . Text::excerpt($text, 50));
        }

        return new self((int) ($m[1] . $m[2] . $fraction), strlen($fraction));
    }

    /**
     * Returns the sum of this number and another.
     *
     * @throws UblException on overflow
     */
    public function add(self $other): self
    {
        return $this->combine($other, 1);
    }

    /**
     * Returns this number minus another.
     *
     * @throws UblException on overflow
     */
    public function sub(self $other): self
    {
        return $this->combine($other, -1);
    }

    /**
     * Returns the exact product of this number and another.
     *
     * @throws UblException on overflow
     */
    public function mul(self $other): self
    {
        return new self(self::mulInt($this->unscaled, $other->unscaled), $this->scale + $other->scale);
    }

    /**
     * Returns this number multiplied by a percentage rate divided by 100.
     *
     * @throws UblException on overflow
     */
    public function mulPercent(self $rate): self
    {
        $product = $this->mul($rate);

        return new self($product->unscaled, $product->scale + 2);
    }

    /**
     * Compares two numbers exactly: -1, 0 or 1.
     *
     * @throws UblException on overflow
     */
    public function compare(self $other): int
    {
        $scale = max($this->scale, $other->scale);

        return self::rescale($this, $scale) <=> self::rescale($other, $scale);
    }

    /**
     * Tells whether two numbers are equal.
     *
     * @throws UblException on overflow
     */
    public function equals(self $other): bool
    {
        return 0 === $this->compare($other);
    }

    /**
     * Tells whether the absolute difference to another number is at most the tolerance.
     *
     * @throws UblException on overflow
     */
    public function within(self $other, self $tolerance): bool
    {
        $diff = $this->sub($other);
        $absolute = new self(abs($diff->unscaled), $diff->scale);

        return $absolute->compare($tolerance) <= 0;
    }

    /**
     * Rounds half away from zero to the given number of decimals; never adds decimals.
     *
     * @throws UblException on overflow
     */
    public function round(int $scale): self
    {
        if ($this->scale <= $scale) {
            return $this;
        }
        $divisor = self::pow10($this->scale - $scale);
        $absolute = abs($this->unscaled);
        $quotient = intdiv($absolute, $divisor);
        if (($absolute % $divisor) * 2 >= $divisor) {
            ++$quotient;
        }

        return new self($this->unscaled < 0 ? -$quotient : $quotient, $scale);
    }

    /**
     * Formats with exactly two decimals, rounding half away from zero.
     *
     * @throws UblException on overflow
     */
    public function toMoney(): string
    {
        if ($this->scale < 2) {
            return new self(self::rescale($this, 2), 2)->toString();
        }

        return $this->round(2)->toString();
    }

    /**
     * Formats the number keeping its own number of decimals.
     */
    public function toString(): string
    {
        $digits = (string) abs($this->unscaled);
        if ($this->scale > 0) {
            $digits = str_pad($digits, $this->scale + 1, '0', STR_PAD_LEFT);
            $digits = substr($digits, 0, -$this->scale) . '.' . substr($digits, -$this->scale);
        }

        return ($this->unscaled < 0 ? '-' : '') . $digits;
    }

    private function combine(self $other, int $sign): self
    {
        $scale = max($this->scale, $other->scale);
        $left = self::rescale($this, $scale);
        $right = self::mulInt(self::rescale($other, $scale), $sign);
        if (abs((float) $left + (float) $right) >= self::LIMIT) {
            throw new UblException('DECIMAL-OVERFLOW', 'decimal overflow');
        }

        return new self($left + $right, $scale);
    }

    private static function rescale(self $number, int $scale): int
    {
        return self::mulInt($number->unscaled, self::pow10($scale - $number->scale));
    }

    private static function mulInt(int $a, int $b): int
    {
        if (abs((float) $a * (float) $b) >= self::LIMIT) {
            throw new UblException('DECIMAL-OVERFLOW', 'decimal overflow');
        }

        return $a * $b;
    }

    private static function pow10(int $n): int
    {
        if ($n > 18) {
            throw new UblException('DECIMAL-OVERFLOW', 'decimal overflow');
        }
        $result = 1;
        for ($i = 0; $i < $n; ++$i) {
            $result *= 10;
        }

        return $result;
    }
}
