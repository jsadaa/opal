<?php

declare(strict_types = 1);

namespace Opal\Type;

use Opal\Result\Result;
use Opal\Type\Double\Exception\DivisionByZero;

/**
 * Float with math functions. Out of their domain, the functions return NaN rather than an Err.
 *
 * @psalm-immutable
 */
final readonly class Double implements \Stringable
{
    private const float TWO_POW_63 = 9_223_372_036_854_775_808.0;

    private float $value;

    private function __construct(float $value)
    {
        $this->value = $value;
    }

    #[\Override]
    public function __toString(): string
    {
        // PHP 8.6 warns when it casts NAN to a string.
        return \is_nan($this->value) ? 'NAN' : (string) $this->value;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Double' => $this->value];
    }

    /** @psalm-pure */
    public static function from(float | int | self $value): self
    {
        if ($value instanceof self) {
            return new self($value->value);
        }

        return new self((float) $value);
    }

    public function abs(): self
    {
        return new self(\abs($this->value));
    }

    public function absDiff(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self(\abs($this->value - $otherValue));
    }

    public function pow(float | int | self $exp): self
    {
        $expValue = $exp instanceof self ? $exp->value : (float) $exp;

        return new self(\pow($this->value, $expValue));
    }

    public function isPositive(): bool
    {
        return $this->value > 0;
    }

    public function isNegative(): bool
    {
        return $this->value < 0;
    }

    public function add(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self($this->value + $otherValue);
    }

    public function sub(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self($this->value - $otherValue);
    }

    public function mul(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self($this->value * $otherValue);
    }

    /** @return Result<Double, DivisionByZero> */
    public function div(float | int | self $other): Result
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        if ($otherValue === 0.0) {
            return Result::err(new DivisionByZero());
        }

        return Result::ok(new self($this->value / $otherValue));
    }

    /** @param callable(float): float $mapper */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return new self($mapper($this->value));
    }

    public function toFloat(): float
    {
        return $this->value;
    }

    /** Truncates, and saturates like `as i64` in Rust: NAN gives 0, beyond the int range PHP_INT_MAX or PHP_INT_MIN. */
    public function toInt(): int
    {
        return self::saturatingInt($this->value);
    }

    /**
     * Inverted or NAN bounds are a bug in the calling code, which Psalm cannot type: like Rust, refuse them.
     *
     * @throws \ValueError if $min > $max or a bound is NAN
     */
    public function clamp(float | int | self $min, float | int | self $max): self
    {
        $minValue = $min instanceof self ? $min->value : (float) $min;
        $maxValue = $max instanceof self ? $max->value : (float) $max;

        // Also true when a bound is NAN, since every comparison with NAN is false.
        if (!($minValue <= $maxValue)) {
            throw new \ValueError('Double::clamp(): $min must not be greater than $max, and neither can be NAN');
        }

        if ($this->value < $minValue) {
            return new self($minValue);
        }

        if ($this->value > $maxValue) {
            return new self($maxValue);
        }

        return new self($this->value);
    }

    /** Compares with ===: prefer approxEq() for computed values. */
    public function eq(float | int | self $other): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return $this->value === $otherValue;
    }

    public function gt(float | int | self $other): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return $this->value > $otherValue;
    }

    public function ge(float | int | self $other): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return $this->value >= $otherValue;
    }

    public function le(float | int | self $other): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return $this->value <= $otherValue;
    }

    public function lt(float | int | self $other): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return $this->value < $otherValue;
    }

    /** -1, 0 or 1. */
    public function cmp(float | int | self $other): Integer
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        if ($this->value < $otherValue) {
            return Integer::from(-1);
        }

        if ($this->value > $otherValue) {
            return Integer::from(1);
        }

        return Integer::from(0);
    }

    public function min(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self(\min($this->value, $otherValue));
    }

    public function max(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        return new self(\max($this->value, $otherValue));
    }

    /** -1, 0 or 1. */
    public function signum(): Integer
    {
        if ($this->value < 0) {
            return Integer::from(-1);
        }

        if ($this->value > 0) {
            return Integer::from(1);
        }

        return Integer::from(0);
    }

    public function ln(): self
    {
        if ($this->value <= 0) {
            return self::nan();
        }

        return new self(\log($this->value));
    }

    public function log(float | self $base): self
    {
        if ($base instanceof self) {
            $base = $base->value;
        }

        if ($this->value <= 0) {
            return self::nan();
        }

        if ($base <= 0 || $base === 1.0) {
            return self::nan();
        }

        return new self(\log($this->value, $base));
    }

    public function log2(): self
    {
        if ($this->value <= 0) {
            return self::nan();
        }

        return new self(\log($this->value, 2));
    }

    public function log10(): self
    {
        if ($this->value <= 0) {
            return self::nan();
        }

        return new self(\log10($this->value));
    }

    public function sqrt(): self
    {
        if ($this->value < 0) {
            return self::nan();
        }

        return new self(\sqrt($this->value));
    }

    public function cbrt(): self
    {
        return new self(($this->value < 0 ? -1.0 : 1.0) * \pow(\abs($this->value), 1.0/3.0));
    }

    public function exp(): self
    {
        return new self(\exp($this->value));
    }

    public function sin(): self
    {
        return new self(\sin($this->value));
    }

    public function cos(): self
    {
        return new self(\cos($this->value));
    }

    public function tan(): self
    {
        return new self(\tan($this->value));
    }

    public function asin(): self
    {
        if ($this->value < -1 || $this->value > 1) {
            return self::nan();
        }

        return new self(\asin($this->value));
    }

    public function acos(): self
    {
        if ($this->value < -1 || $this->value > 1) {
            return self::nan();
        }

        return new self(\acos($this->value));
    }

    public function atan(): self
    {
        return new self(\atan($this->value));
    }

    /** Angle of the point ($x, this value). */
    public function atan2(float | int | self $x): self
    {
        $xValue = $x instanceof self ? $x->value : (float) $x;

        return new self(\atan2($this->value, $xValue));
    }

    public function sinh(): self
    {
        return new self(\sinh($this->value));
    }

    public function cosh(): self
    {
        return new self(\cosh($this->value));
    }

    public function tanh(): self
    {
        return new self(\tanh($this->value));
    }

    public function round(): Integer
    {
        return Integer::from(self::saturatingInt(\round($this->value)));
    }

    public function floor(): Integer
    {
        return Integer::from(self::saturatingInt(\floor($this->value)));
    }

    public function ceil(): Integer
    {
        return Integer::from(self::saturatingInt(\ceil($this->value)));
    }

    public function truncate(): Integer
    {
        return Integer::from(self::saturatingInt($this->value));
    }

    /** x - floor(x): -1.25 gives 0.75. */
    public function fractional(): self
    {
        return new self($this->value - \floor($this->value));
    }

    public function isFinite(): bool
    {
        return \is_finite($this->value);
    }

    public function isInfinite(): bool
    {
        return \is_infinite($this->value);
    }

    public function isNan(): bool
    {
        return \is_nan($this->value);
    }

    public function isInteger(): bool
    {
        return $this->value === (float) (int) $this->value;
    }

    public function approxEq(float | int | self $other, float | self $epsilon = 1.0e-9): bool
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;
        $epsilonValue = $epsilon instanceof self ? $epsilon->value : $epsilon;

        return \abs($this->value - $otherValue) <= $epsilonValue;
    }

    /** Same as fmod(). NaN for 0. */
    public function rem(float | int | self $other): self
    {
        $otherValue = $other instanceof self ? $other->value : (float) $other;

        if ($otherValue === 0.0) {
            return self::nan();
        }

        return new self(\fmod($this->value, $otherValue));
    }

    public static function pi(): self
    {
        return new self(\M_PI);
    }

    public static function e(): self
    {
        return new self(\M_E);
    }

    public static function infinity(): self
    {
        return new self(\INF);
    }

    public static function negInfinity(): self
    {
        return new self(-\INF);
    }

    /** @psalm-pure */
    public static function nan(): self
    {
        return new self(\NAN);
    }

    /** From degrees. */
    public function toRadians(): self
    {
        return new self($this->value * \M_PI / 180.0);
    }

    /** From radians. */
    public function toDegrees(): self
    {
        return new self($this->value * 180.0 / \M_PI);
    }

    /**
     * A plain (int) cast gives an arbitrary value, with a warning, for NAN, INF or anything beyond the int range.
     *
     * @psalm-pure
     */
    private static function saturatingInt(float $value): int
    {
        if (\is_nan($value)) {
            return 0;
        }

        // PHP_INT_MAX is 2^63 - 1, which a float cannot hold: (float) PHP_INT_MAX is already 2^63.
        if ($value >= self::TWO_POW_63) {
            return \PHP_INT_MAX;
        }

        if ($value < -self::TWO_POW_63) {
            return \PHP_INT_MIN;
        }

        return (int) $value;
    }
}
