<?php

declare(strict_types = 1);

namespace Opal\Type;

use Opal\Result\Result;
use Opal\Type\Integer\Exception\DivisionByZero;
use Opal\Type\Integer\Exception\IntegerOverflow;
use Opal\Type\Integer\Exception\InvalidLogarithmInput;
use Opal\Type\Integer\Exception\NegativeExponent;
use Opal\Type\Integer\Exception\NegativeSqrtInput;

/**
 * Checked (checked*), saturating (saturating*) and wrapping (add, sub, mul) integer arithmetic.
 *
 * @psalm-immutable
 */
final readonly class Integer implements \Stringable
{
    private int $value;

    private function __construct(int $value)
    {
        $this->value = $value;
    }

    #[\Override]
    public function __toString(): string
    {
        return (string) $this->value;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Integer' => $this->value];
    }

    /** @psalm-pure */
    public static function from(int $value): self
    {
        return new self($value);
    }

    /**
     * Err for PHP_INT_MIN, whose absolute value does not fit in an int.
     *
     * @return Result<self, IntegerOverflow>
     */
    public function abs(): Result
    {
        if ($this->value === \PHP_INT_MIN) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self(\abs($this->value)));
    }

    /**
     * Err when the difference exceeds PHP_INT_MAX.
     *
     * @return Result<self, IntegerOverflow>
     */
    public function absDiff(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $diff = $this->value - $other;

        if (\is_float($diff)) {
            return Result::err(new IntegerOverflow());
        }

        if ($diff === \PHP_INT_MIN) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self(\abs($diff)));
    }

    /** @return Result<self, NegativeExponent|IntegerOverflow> */
    public function pow(int | self $exponent): Result
    {
        if ($exponent instanceof self) {
            $exponent = $exponent->value;
        }

        if ($exponent < 0) {
            return Result::err(new NegativeExponent());
        }

        $power = $this->value ** $exponent;

        if (\is_float($power)) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self($power));
    }

    public function isPositive(): bool
    {
        return $this->value > 0;
    }

    public function isNegative(): bool
    {
        return $this->value < 0;
    }

    /** Wraps on overflow, in two's complement. */
    public function add(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingAdd($this->value, $other));
    }

    /** Wraps on overflow, in two's complement. */
    public function sub(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingSub($this->value, $other));
    }

    /** Wraps on overflow, in two's complement. */
    public function mul(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingMul($this->value, $other));
    }

    /**
     * Truncates toward zero. PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like add(), sub() and mul().
     *
     * @param int<1, max>|self $other
     * @return Result<self, DivisionByZero>
     */
    public function div(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            return Result::ok(new self(\PHP_INT_MIN));
        }

        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    /**
     * Rounds toward negative infinity. PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like div().
     *
     * @param int<1, max>|self $other
     * @return Result<self, DivisionByZero>
     */
    public function divFloor(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            return Result::ok(new self(\PHP_INT_MIN));
        }

        $quotient = \intdiv($this->value, $other);

        if ($this->value % $other !== 0 && ($this->value < 0) !== ($other < 0)) {
            $quotient--;
        }

        return Result::ok(new self($quotient));
    }

    /**
     * Rounds toward positive infinity. PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like div().
     *
     * @param int<1, max>|self $other
     * @return Result<self, DivisionByZero>
     */
    public function divCeil(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            return Result::ok(new self(\PHP_INT_MIN));
        }

        $quotient = \intdiv($this->value, $other);

        if ($this->value % $other !== 0 && ($this->value < 0) === ($other < 0)) {
            $quotient++;
        }

        return Result::ok(new self($quotient));
    }

    /** @return Result<self, IntegerOverflow> */
    public function checkedAdd(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $sum = $this->value + $other;

        if (\is_float($sum)) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self($sum));
    }

    /** @return Result<self, IntegerOverflow> */
    public function checkedSub(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $diff = $this->value - $other;

        if (\is_float($diff)) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self($diff));
    }

    /** @return Result<self, IntegerOverflow> */
    public function checkedMul(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $product = $this->value * $other;

        if (\is_float($product)) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self($product));
    }

    /**
     * Err(IntegerOverflow) for PHP_INT_MIN / -1.
     *
     * @param int<1, max>|self $other
     * @return Result<self, IntegerOverflow|DivisionByZero>
     */
    public function checkedDiv(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            return Result::err(new IntegerOverflow());
        }

        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    public function saturatingAdd(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $sum = $this->value + $other;

        if ($sum <= \PHP_INT_MIN) {
            return new self(\PHP_INT_MIN);
        }

        if ($sum >= \PHP_INT_MAX) {
            return new self(\PHP_INT_MAX);
        }

        return new self($sum);
    }

    public function saturatingSub(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $diff = $this->value - $other;

        if ($diff <= \PHP_INT_MIN) {
            return new self(\PHP_INT_MIN);
        }

        if ($diff >= \PHP_INT_MAX) {
            return new self(\PHP_INT_MAX);
        }

        return new self($diff);
    }

    public function saturatingMul(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $product = $this->value * $other;

        if ($product <= \PHP_INT_MIN) {
            return new self(\PHP_INT_MIN);
        }

        if ($product >= \PHP_INT_MAX) {
            return new self(\PHP_INT_MAX);
        }

        return new self($product);
    }

    /**
     * PHP_INT_MIN / -1 gives PHP_INT_MAX.
     *
     * @param int<1, max>|self $other
     * @return Result<self, DivisionByZero>
     */
    public function saturatingDiv(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            return Result::ok(new self(\PHP_INT_MAX));
        }

        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    /**
     * Floor of the logarithm. Exact for an integer base; a fractional base, e included, goes through floats.
     * Err for a value <= 0, a base <= 0 or a base of 1.
     *
     * @return Result<self, InvalidLogarithmInput>
     */
    public function log(float $base = \M_E): Result
    {
        if ($this->value <= 0 || $base <= 0 || \abs($base - 1.0) < 1e-9) {
            return Result::err(new InvalidLogarithmInput());
        }

        // A base at or beyond PHP_INT_MAX exceeds every int value.
        if ($base >= \PHP_INT_MAX) {
            return Result::ok(new self(0));
        }

        if ($base >= 2.0 && \floor($base) === $base) {
            /** @var int<2, max> $intBase */
            $intBase = (int) $base;

            return Result::ok(new self(self::integerLog($this->value, $intBase)));
        }

        return Result::ok(new self((int) (\floor(\log((float) ($this->value), $base)))));
    }

    /**
     * Exact floor.
     *
     * @return Result<self, InvalidLogarithmInput>
     */
    public function log2(): Result
    {
        if ($this->value <= 0) {
            return Result::err(new InvalidLogarithmInput());
        }

        return Result::ok(new self(self::integerLog($this->value, 2)));
    }

    /**
     * Exact floor.
     *
     * @return Result<self, InvalidLogarithmInput>
     */
    public function log10(): Result
    {
        if ($this->value <= 0) {
            return Result::err(new InvalidLogarithmInput());
        }

        return Result::ok(new self(self::integerLog($this->value, 10)));
    }

    /**
     * Exact floor.
     *
     * @return Result<self, NegativeSqrtInput>
     */
    public function sqrt(): Result
    {
        if ($this->value < 0) {
            return Result::err(new NegativeSqrtInput());
        }

        $root = (int) \sqrt((float) $this->value);

        // The float estimate can be off by one above 2^52: settle it with integer division.
        while ($root > 0 && $root > \intdiv($this->value, $root)) {
            $root--;
        }

        while ($root + 1 <= \intdiv($this->value, $root + 1)) {
            $root++;
        }

        return Result::ok(new self($root));
    }

    /** -1, 0 or 1. */
    public function signum(): self
    {
        if ($this->value > 0) {
            return new self(1);
        }

        if ($this->value < 0) {
            return new self(-1);
        }

        return new self(0);
    }

    public function eq(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value === $other->value;
        }

        return $this->value === $other;
    }

    public function gt(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value > $other->value;
        }

        return $this->value > $other;
    }

    public function ge(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value >= $other->value;
        }

        return $this->value >= $other;
    }

    public function le(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value <= $other->value;
        }

        return $this->value <= $other;
    }

    public function lt(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value < $other->value;
        }

        return $this->value < $other;
    }

    /** @param callable(int): int $mapper */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return new self($mapper($this->value));
    }

    public function toInt(): int
    {
        return $this->value;
    }

    public function toFloat(): float
    {
        return (float) $this->value;
    }

    /**
     * Inverted bounds are a bug in the calling code, which Psalm cannot type: like Rust, refuse them.
     *
     * @throws \ValueError if $min > $max
     */
    public function clamp(int | self $min, int | self $max): self
    {
        if ($min instanceof self) {
            $min = $min->value;
        }

        if ($max instanceof self) {
            $max = $max->value;
        }

        if ($min > $max) {
            throw new \ValueError(\sprintf('Integer::clamp(): $min (%d) must not be greater than $max (%d)', $min, $max));
        }

        if ($this->value < $min) {
            return new self($min);
        }

        if ($this->value > $max) {
            return new self($max);
        }

        return new self($this->value);
    }

    /** False for 0. */
    public function isMultipleOf(int | self $other): bool
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            return false;
        }

        return $this->value % $other === 0;
    }

    public function isEven(): bool
    {
        return $this->value % 2 === 0;
    }

    public function isOdd(): bool
    {
        return $this->value % 2 !== 0;
    }

    public function min(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return $this->value < $other ? new self($this->value) : new self($other);
    }

    public function max(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return $this->value > $other ? new self($this->value) : new self($other);
    }

    /** -1, 0 or 1. */
    public function cmp(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value <=> $other);
    }

    public function and(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value & $other);
    }

    public function or(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value | $other);
    }

    public function xor(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value ^ $other);
    }

    public function not(): self
    {
        return new self(~$this->value);
    }

    public function leftShift(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value << $other);
    }

    public function rightShift(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value >> $other);
    }

    /** @psalm-pure */
    public static function maximum(): self
    {
        return self::from(\PHP_INT_MAX);
    }

    public static function minimum(): self
    {
        return self::from(\PHP_INT_MIN);
    }

    /** @psalm-pure */
    private static function wrappingAdd(int $a, int $b): int
    {
        $sum = $a + $b;

        if (\is_int($sum)) {
            return $sum;
        }

        // PHP promotes an overflowing sum to float. Shifting both operands by 2^63 keeps the sum in range
        // and yields the two's complement result directly.
        return $a > 0
            ? ($a + \PHP_INT_MIN) + ($b + \PHP_INT_MIN)
            : ($a - \PHP_INT_MIN) + ($b - \PHP_INT_MIN);
    }

    /** @psalm-pure */
    private static function wrappingSub(int $a, int $b): int
    {
        $difference = $a - $b;

        if (\is_int($difference)) {
            return $difference;
        }

        // Same shift as wrappingAdd(), in the direction that keeps each step in range.
        return $a >= 0
            ? ($a + \PHP_INT_MIN) - ($b - \PHP_INT_MIN)
            : ($a - \PHP_INT_MIN) - ($b + \PHP_INT_MIN);
    }

    /**
     * Low 64 bits of the product, as a two's complement int.
     *
     * PHP has no unsigned or wrapping integer multiplication: an overflowing product becomes a float
     * and its low bits are lost. Long multiplication on four 16-bit limbs keeps every partial product
     * and carry within a signed int, and only the partial products that land in the low 64 bits are summed.
     *
     * @see https://en.wikipedia.org/wiki/Multiplication_algorithm#Long_multiplication
     * @see Henry S. Warren, Hacker's Delight, 2nd ed., section 8-1 "Multiword Multiplication"
     * @psalm-pure
     */
    private static function wrappingMul(int $a, int $b): int
    {
        $a0 = $a & 0xFFFF;
        $a1 = ($a >> 16) & 0xFFFF;
        $a2 = ($a >> 32) & 0xFFFF;
        $a3 = ($a >> 48) & 0xFFFF;
        $b0 = $b & 0xFFFF;
        $b1 = ($b >> 16) & 0xFFFF;
        $b2 = ($b >> 32) & 0xFFFF;
        $b3 = ($b >> 48) & 0xFFFF;

        $limb = $a0 * $b0;
        $r0 = $limb & 0xFFFF;
        $limb = ($limb >> 16) + $a0 * $b1 + $a1 * $b0;
        $r1 = $limb & 0xFFFF;
        $limb = ($limb >> 16) + $a0 * $b2 + $a1 * $b1 + $a2 * $b0;
        $r2 = $limb & 0xFFFF;
        $limb = ($limb >> 16) + $a0 * $b3 + $a1 * $b2 + $a2 * $b1 + $a3 * $b0;
        $r3 = $limb & 0xFFFF;

        return ($r3 << 48) | ($r2 << 32) | ($r1 << 16) | $r0;
    }

    /**
     * @param int<1, max> $value
     * @param int<2, max> $base
     * @psalm-pure
     */
    private static function integerLog(int $value, int $base): int
    {
        $log = 0;

        while ($value >= $base) {
            $value = \intdiv($value, $base);
            $log++;
        }

        return $log;
    }

    /** @psalm-pure */
    private static function overflowsOnDivision(int $dividend, int $divisor): bool
    {
        return $dividend === \PHP_INT_MIN && $divisor === -1;
    }
}
