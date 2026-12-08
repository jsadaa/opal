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
 * Represents an immutable wrapper around a PHP integer with safe operations.
 *
 * @psalm-immutable
 */
final readonly class Integer implements \Stringable {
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

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['Integer' => $this->value];
    }

    /**
     * Creates a new Integer instance from a native PHP integer.
     *
     * @param int $value The integer value to wrap
     * @return self A new Integer instance
     * @psalm-pure
     */
    public static function of(int $value): self
    {
        return new self($value);
    }

    /**
     * Returns the absolute value of this integer.
     *
     * Returns Err(IntegerOverflow) for PHP_INT_MIN, since abs(PHP_INT_MIN)
     * is not representable as a PHP integer (it would be PHP_INT_MAX + 1).
     *
     * @return Result<self, IntegerOverflow> A Result containing the absolute value or an overflow error
     */
    public function abs(): Result
    {
        if ($this->value === \PHP_INT_MIN) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow> */
        return Result::ok(new self(\abs($this->value)));
    }

    /**
     * Returns the absolute difference between this integer and another value.
     *
     * Returns Err(IntegerOverflow) when the result is not representable as a PHP int,
     * including the abs(PHP_INT_MIN) edge case.
     *
     * @param int|self $other The value to compute the absolute difference with
     * @return Result<self, IntegerOverflow> A Result containing the absolute difference or an overflow error
     */
    public function absDiff(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $diff = $this->value - $other;

        if (\is_float($diff)) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        if ($diff === \PHP_INT_MIN) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow> */
        return Result::ok(new self(\abs($diff)));
    }

    /**
     * Raises this integer to the power of the given exponent.
     * Returns an error if the exponent is negative, as integer exponentiation
     * cannot represent fractional results, or if the result overflows.
     *
     * @param int|self $exponent The exponent to raise this integer to
     * @return Result<self, NegativeExponent|IntegerOverflow> A Result containing the power or an error
     */
    public function pow(int | self $exponent): Result
    {
        if ($exponent instanceof self) {
            $exponent = $exponent->value;
        }

        if ($exponent < 0) {
            /** @var Result<self, NegativeExponent|IntegerOverflow> */
            return Result::err(new NegativeExponent());
        }

        $power = $this->value ** $exponent;

        if (\is_float($power)) {
            /** @var Result<self, NegativeExponent|IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, NegativeExponent|IntegerOverflow> */
        return Result::ok(new self($power));
    }

    /**
     * Checks if this integer is positive (greater than 0).
     *
     * @return bool True if the integer is positive
     */
    public function isPositive(): bool
    {
        return $this->value > 0;
    }

    /**
     * Checks if this integer is negative (less than 0).
     *
     * @return bool True if the integer is negative
     */
    public function isNegative(): bool
    {
        return $this->value < 0;
    }

    /**
     * Adds another integer to this one and returns the result.
     *
     * WARNING: This operation uses wrapping arithmetic. On overflow, the result
     * silently wraps around. Use overflowingAdd() for checked arithmetic or
     * saturatingAdd() for saturating arithmetic.
     *
     * @param int|self $other The value to add
     * @return self A new Integer with the sum
     */
    public function add(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingAdd($this->value, $other));
    }

    /**
     * Subtracts another integer from this one and returns the result.
     *
     * WARNING: This operation uses wrapping arithmetic. On overflow, the result
     * silently wraps around. Use overflowingSub() for checked arithmetic or
     * saturatingSub() for saturating arithmetic.
     *
     * @param int|self $other The value to subtract
     * @return self A new Integer with the difference
     */
    public function sub(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingSub($this->value, $other));
    }

    /**
     * Multiplies this integer by another one and returns the result.
     *
     * WARNING: This operation uses wrapping arithmetic. On overflow, the result
     * silently wraps around. Use overflowingMul() for checked arithmetic or
     * saturatingMul() for saturating arithmetic.
     *
     * @param int|self $other The value to multiply by
     * @return self A new Integer with the product
     */
    public function mul(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self(self::wrappingMul($this->value, $other));
    }

    /**
     * Divides this integer by another one and returns the result.
     * Returns an error if the divisor is zero.
     *
     * Truncates towards zero. PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like add(), sub() and mul().
     *
     * @param int<1, max>|self $other The divisor
     * @return Result<self, DivisionByZero> A Result containing either the quotient or an error
     */
    public function div(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            /** @var Result<self, DivisionByZero> */
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            /** @var Result<self, DivisionByZero> */
            return Result::ok(new self(\PHP_INT_MIN));
        }

        /** @var Result<self, DivisionByZero> */
        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    /**
     * Divides this integer by another one and returns the floor of the result.
     * Returns an error if the divisor is zero.
     *
     * PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like div().
     *
     * @param int<1, max>|self $other The divisor
     * @return Result<self, DivisionByZero> A Result containing either the floor quotient or an error
     */
    public function divFloor(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            /** @var Result<self, DivisionByZero> */
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            /** @var Result<self, DivisionByZero> */
            return Result::ok(new self(\PHP_INT_MIN));
        }

        $quotient = \intdiv($this->value, $other);

        if ($this->value % $other !== 0 && ($this->value < 0) !== ($other < 0)) {
            $quotient--;
        }

        /** @var Result<self, DivisionByZero> */
        return Result::ok(new self($quotient));
    }

    /**
     * Divides this integer by another one and returns the ceiling of the result.
     * Returns an error if the divisor is zero.
     *
     * PHP_INT_MIN / -1 wraps to PHP_INT_MIN, like div().
     *
     * @param int<1, max>|self $other The divisor
     * @return Result<self, DivisionByZero> A Result containing either the ceiling quotient or an error
     */
    public function divCeil(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            /** @var Result<self, DivisionByZero> */
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            /** @var Result<self, DivisionByZero> */
            return Result::ok(new self(\PHP_INT_MIN));
        }

        $quotient = \intdiv($this->value, $other);

        if ($this->value % $other !== 0 && ($this->value < 0) === ($other < 0)) {
            $quotient++;
        }

        /** @var Result<self, DivisionByZero> */
        return Result::ok(new self($quotient));
    }

    /**
     * Adds another integer, checking for overflow.
     * Returns an error on overflow.
     *
     * @param int|self $other The value to add
     * @return Result<self, IntegerOverflow> A Result containing either the sum or an overflow error
     */
    public function overflowingAdd(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $sum = $this->value + $other;

        if (\is_float($sum)) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow> */
        return Result::ok(new self($sum));
    }

    /**
     * Subtracts another integer, checking for overflow.
     * Returns an error on overflow.
     *
     * @param int|self $other The value to subtract
     * @return Result<self, IntegerOverflow> A Result containing either the difference or an overflow error
     */
    public function overflowingSub(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $diff = $this->value - $other;

        if (\is_float($diff)) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow> */
        return Result::ok(new self($diff));
    }

    /**
     * Multiplies by another integer, checking for overflow.
     * Returns an error on overflow.
     *
     * @param int|self $other The value to multiply by
     * @return Result<self, IntegerOverflow> A Result containing either the product or an overflow error
     */
    public function overflowingMul(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        $product = $this->value * $other;

        if (\is_float($product)) {
            /** @var Result<self, IntegerOverflow> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow> */
        return Result::ok(new self($product));
    }

    /**
     * Divides by another integer, checking for overflow.
     * Returns an error on overflow or if the divisor is zero.
     *
     * @param int<1, max>|self $other The divisor
     * @return Result<self, IntegerOverflow|DivisionByZero> A Result containing either the quotient or an error
     */
    public function overflowingDiv(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            /** @var Result<self, IntegerOverflow|DivisionByZero> */
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            /** @var Result<self, IntegerOverflow|DivisionByZero> */
            return Result::err(new IntegerOverflow());
        }

        /** @var Result<self, IntegerOverflow|DivisionByZero> */
        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    /**
     * Adds another integer, saturating at the integer bounds.
     *
     * @param int|self $other The value to add
     * @return self A new Integer with the saturated sum
     */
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

    /**
     * Subtracts another integer, saturating at the integer bounds.
     *
     * @param int|self $other The value to subtract
     * @return self A new Integer with the saturated difference
     */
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

    /**
     * Multiplies by another integer, saturating at the integer bounds.
     *
     * @param int|self $other The value to multiply by
     * @return self A new Integer with the saturated product
     */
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
     * Divides by another integer, saturating at the integer bounds.
     * Returns an error if the divisor is zero.
     *
     * @param int<1, max>|self $other The divisor
     * @return Result<self, DivisionByZero> A Result containing either the saturated quotient or an error
     */
    public function saturatingDiv(int | self $other): Result
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        if ($other === 0) {
            /** @var Result<self, DivisionByZero> */
            return Result::err(new DivisionByZero());
        }

        if (self::overflowsOnDivision($this->value, $other)) {
            /** @var Result<self, DivisionByZero> */
            return Result::ok(new self(\PHP_INT_MAX));
        }

        /** @var Result<self, DivisionByZero> */
        return Result::ok(new self(\intdiv($this->value, $other)));
    }

    /**
     * Returns the logarithm of the integer with respect to an arbitrary base (floor value).
     * Returns an error for values <= 0, base <= 0, or base = 1.
     *
     * @param float $base The base for the logarithm (default: \M_E for natural logarithm)
     * @return Result<self, InvalidLogarithmInput> A Result containing the logarithm or an error
     */
    public function log(float $base = \M_E): Result
    {
        if ($this->value <= 0 || $base <= 0 || \abs($base - 1.0) < 1e-9) {
            /** @var Result<self, InvalidLogarithmInput> */
            return Result::err(new InvalidLogarithmInput());
        }

        // A base at or beyond PHP_INT_MAX exceeds every int value.
        if ($base >= \PHP_INT_MAX) {
            /** @var Result<self, InvalidLogarithmInput> */
            return Result::ok(new self(0));
        }

        if ($base >= 2.0 && \floor($base) === $base) {
            /** @var int<2, max> $intBase */
            $intBase = (int) $base;

            /** @var Result<self, InvalidLogarithmInput> */
            return Result::ok(new self(self::integerLog($this->value, $intBase)));
        }

        /** @var Result<self, InvalidLogarithmInput> */
        return Result::ok(new self((int) (\floor(\log((float) ($this->value), $base)))));
    }

    /**
     * Returns the base-2 logarithm of the integer as an integer (floor value).
     * Returns an error for values <= 0.
     *
     * @return Result<self, InvalidLogarithmInput> A Result containing the logarithm or an error
     */
    public function log2(): Result
    {
        if ($this->value <= 0) {
            /** @var Result<self, InvalidLogarithmInput> */
            return Result::err(new InvalidLogarithmInput());
        }

        /** @var Result<self, InvalidLogarithmInput> */
        return Result::ok(new self(self::integerLog($this->value, 2)));
    }

    /**
     * Returns the base-10 logarithm of the integer as an integer (floor value).
     * Returns an error for values <= 0.
     *
     * @return Result<self, InvalidLogarithmInput> A Result containing the logarithm or an error
     */
    public function log10(): Result
    {
        if ($this->value <= 0) {
            /** @var Result<self, InvalidLogarithmInput> */
            return Result::err(new InvalidLogarithmInput());
        }

        /** @var Result<self, InvalidLogarithmInput> */
        return Result::ok(new self(self::integerLog($this->value, 10)));
    }

    /**
     * Returns the integer square root (floor value).
     * Returns an error for negative numbers.
     *
     * @return Result<self, NegativeSqrtInput> A Result containing the square root or an error
     */
    public function sqrt(): Result
    {
        if ($this->value < 0) {
            /** @var Result<self, NegativeSqrtInput> */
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

        /** @var Result<self, NegativeSqrtInput> */
        return Result::ok(new self($root));
    }

    /**
     * Returns the sign of the integer as -1, 0, or 1.
     *
     * @return self A new Integer with the sign (-1, 0, or 1)
     */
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

    /**
     * Checks if this integer equals another value.
     *
     * @param int|self $other The value to compare with
     * @return bool True if the integers are equal
     */
    public function eq(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value === $other->value;
        }

        return $this->value === $other;
    }

    /**
     * Checks if this integer is greater than another value.
     *
     * @param int|self $other The value to compare with
     * @return bool True if this integer is greater than the other
     */
    public function gt(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value > $other->value;
        }

        return $this->value > $other;
    }

    /**
     * Checks if this integer is greater than or equal to another value.
     *
     * @param int|self $other The value to compare with
     * @return bool True if this integer is greater than or equal to the other
     */
    public function ge(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value >= $other->value;
        }

        return $this->value >= $other;
    }

    /**
     * Checks if this integer is less than or equal to another value.
     *
     * @param int|self $other The value to compare with
     * @return bool True if this integer is less than or equal to the other
     */
    public function le(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value <= $other->value;
        }

        return $this->value <= $other;
    }

    /**
     * Checks if this integer is less than another value.
     *
     * @param int|self $other The value to compare with
     * @return bool True if this integer is less than the other
     */
    public function lt(int | self $other): bool
    {
        if ($other instanceof self) {
            return $this->value < $other->value;
        }

        return $this->value < $other;
    }

    /**
     * Applies a function to the integer value and returns a new Integer.
     *
     * @param callable(int): int $mapper The function to apply
     * @return self A new Integer with the function applied
     */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return new self($mapper($this->value));
    }

    /**
     * Converts the Integer to a native PHP integer.
     *
     * @return int The wrapped integer value
     */
    public function toInt(): int
    {
        return $this->value;
    }

    /**
     * Returns the Integer as a native float
     */
    public function toFloat(): float
    {
        return (float) $this->value;
    }

    /**
     * Clamps this integer between min and max values (inclusive).
     *
     * @param int|self $min The minimum value (inclusive)
     * @param int|self $max The maximum value (inclusive)
     * @return self A new Integer clamped between min and max
     */
    public function clamp(int | self $min, int | self $max): self
    {
        if ($min instanceof self) {
            $min = $min->value;
        }

        if ($max instanceof self) {
            $max = $max->value;
        }

        if ($this->value < $min) {
            return new self($min);
        }

        if ($this->value > $max) {
            return new self($max);
        }

        return new self($this->value);
    }

    /**
     * Checks if this integer is a multiple of another integer.
     * Returns false if the divisor is zero.
     *
     * @param int|self $other The divisor to check
     * @return bool True if this integer is a multiple of the divisor
     */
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

    /**
     * Checks if this integer is even.
     *
     * @return bool True if the integer is even
     */
    public function isEven(): bool
    {
        return $this->value % 2 === 0;
    }

    /**
     * Checks if this integer is odd.
     *
     * @return bool True if the integer is odd
     */
    public function isOdd(): bool
    {
        return $this->value % 2 !== 0;
    }

    /**
     * Returns the minimum of this integer and another value.
     *
     * @param int|self $other The value to compare with
     * @return self A new Integer with the minimum value
     */
    public function min(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return $this->value < $other ? new self($this->value) : new self($other);
    }

    /**
     * Returns the maximum of this integer and another value.
     *
     * @param int|self $other The value to compare with
     * @return self A new Integer with the maximum value
     */
    public function max(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return $this->value > $other ? new self($this->value) : new self($other);
    }

    /**
     * Compares this integer with another value.
     * Returns -1 if this < other, 0 if this == other, 1 if this > other.
     *
     * @param int|self $other The value to compare with
     * @return self A new Integer containing -1, 0, or 1 as this integer is less than, equal to, or greater than the other
     */
    public function cmp(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value <=> $other);
    }

    /**
     * Performs a bitwise AND operation with another integer.
     *
     * @param int|self $other The value to AND with
     * @return self A new Integer with the result of the AND operation
     */
    public function and(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value & $other);
    }

    /**
     * Performs a bitwise OR operation with another integer.
     *
     * @param int|self $other The value to OR with
     * @return self A new Integer with the result of the OR operation
     */
    public function or(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value | $other);
    }

    /**
     * Performs a bitwise XOR operation with another integer.
     *
     * @param int|self $other The value to XOR with
     * @return self A new Integer with the result of the XOR operation
     */
    public function xor(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value ^ $other);
    }

    /**
     * Performs a bitwise NOT operation on this integer.
     *
     * @return self A new Integer with the result of the NOT operation
     */
    public function not(): self
    {
        return new self(~$this->value);
    }

    /**
     * Performs a left shift operation on this integer.
     *
     * @param int|self $other The number of bits to shift left
     * @return self A new Integer with the result of the left shift operation
     */
    public function leftShift(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value << $other);
    }

    /**
     * Performs a right shift operation on this integer.
     *
     * @param int|self $other The number of bits to shift right
     * @return self A new Integer with the result of the right shift operation
     */
    public function rightShift(int | self $other): self
    {
        if ($other instanceof self) {
            $other = $other->value;
        }

        return new self($this->value >> $other);
    }

    /**
     * Returns the maximum value that can be represented by this integer type.
     *
     * @return self A new Integer with the maximum value
     *
     * @psalm-pure
     */
    public static function maximum(): self
    {
        return self::of(\PHP_INT_MAX);
    }

    /**
     * Returns the minimum value that can be represented by this integer type.
     *
     * @return self A new Integer with the minimum value
     */
    public static function minimum(): self
    {
        return self::of(\PHP_INT_MIN);
    }

    /**
     * @psalm-pure
     */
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

    /**
     * @psalm-pure
     */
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

    /**
     * @psalm-pure
     */
    private static function overflowsOnDivision(int $dividend, int $divisor): bool
    {
        return $dividend === \PHP_INT_MIN && $divisor === -1;
    }
}
