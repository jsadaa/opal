<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Integer;

use Opal\Type\Integer;
use Opal\Type\Integer\Exception\IntegerOverflow;
use PHPUnit\Framework\TestCase;

final class IntegerEdgeCaseTest extends TestCase
{
    public function testEdgeCaseAddZero(): void
    {
        $a = Integer::from(42);
        $zero = Integer::from(0);

        $result = $a->add($zero);

        $this->assertSame(42, $result->toInt());
        $this->assertNotSame($a, $result);
    }

    public function testEdgeCaseSubtractSelf(): void
    {
        $a = Integer::from(42);

        $result = $a->sub($a);

        $this->assertSame(0, $result->toInt());
    }

    public function testEdgeCaseMultiplyByZero(): void
    {
        $a = Integer::from(42);
        $zero = Integer::from(0);

        $result = $a->mul($zero);

        $this->assertSame(0, $result->toInt());
    }

    public function testEdgeCaseMultiplyByOne(): void
    {
        $a = Integer::from(42);
        $one = Integer::from(1);

        $result = $a->mul($one);

        $this->assertSame(42, $result->toInt());
        $this->assertNotSame($a, $result);
    }

    public function testEdgeCaseDivideBySelf(): void
    {
        $a = Integer::from(42);

        $result = $a->div($a);

        $this->assertTrue($result->isOk());
        $this->assertSame(1, $result->unwrap()->toInt());
    }

    public function testEdgeCaseDivideZeroByNumber(): void
    {
        $zero = Integer::from(0);
        $a = Integer::from(42);

        $result = $zero->div($a);

        $this->assertTrue($result->isOk());
        $this->assertSame(0, $result->unwrap()->toInt());
    }

    public function testEdgeCaseDivideAtIntegerBoundary(): void
    {
        $min = Integer::from(\PHP_INT_MIN);
        $negOne = Integer::from(-1);

        $result = $min->div($negOne);

        $this->assertEquals(\PHP_INT_MIN, $result->unwrap()->toInt());
    }

    public function testDivKeepsPrecisionOnLargeValues(): void
    {
        $large = Integer::from(\PHP_INT_MAX)->div(2);
        $negative = Integer::from(-7)->div(2);

        $this->assertSame(4_611_686_018_427_387_903, $large->unwrap()->toInt());
        $this->assertSame(-3, $negative->unwrap()->toInt());
    }

    public function testDivFloorKeepsPrecisionOnLargeValues(): void
    {
        foreach ([
            [\PHP_INT_MAX, 2, 4_611_686_018_427_387_903],
            [-7, 2, -4],
            [7, -2, -4],
            [\PHP_INT_MIN, -1, \PHP_INT_MIN],
        ] as [$value, $divisor, $expected]) {
            $quotient = Integer::from($value)->divFloor($divisor);

            $this->assertSame($expected, $quotient->unwrap()->toInt());
        }
    }

    public function testDivCeilKeepsPrecisionOnLargeValues(): void
    {
        foreach ([
            [\PHP_INT_MAX - 1, 2, 4_611_686_018_427_387_903],
            [\PHP_INT_MAX, 2, 4_611_686_018_427_387_904],
            [-7, 2, -3],
            [\PHP_INT_MIN, -1, \PHP_INT_MIN],
        ] as [$value, $divisor, $expected]) {
            $quotient = Integer::from($value)->divCeil($divisor);

            $this->assertSame($expected, $quotient->unwrap()->toInt());
        }
    }

    public function testEdgeCaseAbsOfMinInt(): void
    {
        $min = Integer::from(\PHP_INT_MIN);

        // |PHP_INT_MIN| is PHP_INT_MAX + 1.
        $result = $min->abs();

        $this->assertTrue($result->isErr());
    }

    public function testEdgeCasePowWithNegativeBase(): void
    {
        $negative = Integer::from(-2);

        $pow2 = $negative->pow(2)->unwrap();
        $pow3 = $negative->pow(3)->unwrap();

        $this->assertSame(4, $pow2->toInt());
        $this->assertSame(-8, $pow3->toInt());
    }

    public function testEdgeCasePowWithZeroBase(): void
    {
        $zero = Integer::from(0);

        $pow0 = $zero->pow(0)->unwrap();
        $pow1 = $zero->pow(1)->unwrap();
        $pow2 = $zero->pow(2)->unwrap();

        $this->assertSame(1, $pow0->toInt(), '0^0 should be 1 (mathematical convention)');
        $this->assertSame(0, $pow1->toInt());
        $this->assertSame(0, $pow2->toInt());
    }

    public function testEdgeCaseSqrtOfPerfectSquare(): void
    {
        $a = Integer::from(144);

        $result = $a->sqrt()->unwrap();

        $this->assertSame(12, $result->toInt());
    }

    public function testEdgeCaseSqrtOfOne(): void
    {
        $one = Integer::from(1);

        $result = $one->sqrt()->unwrap();

        $this->assertSame(1, $result->toInt());
    }

    public function testEdgeCaseSqrtOfZero(): void
    {
        $zero = Integer::from(0);

        $result = $zero->sqrt()->unwrap();

        $this->assertSame(0, $result->toInt());
    }

    public function testEdgeCaseCheckedAddNearBoundary(): void
    {
        $nearMax = Integer::from(\PHP_INT_MAX - 10);
        $small = Integer::from(5);

        $result = $nearMax->checkedAdd($small);

        $this->assertTrue($result->isOk());
        $this->assertSame(\PHP_INT_MAX - 5, $result->unwrap()->toInt());

        $large = Integer::from(15);
        $overflow = $nearMax->checkedAdd($large);

        $this->assertTrue($overflow->isErr());
        $this->assertInstanceOf(IntegerOverflow::class, $overflow->unwrapErr());
    }

    public function testEdgeCaseSaturatingAddNearBoundary(): void
    {
        $nearMax = Integer::from(\PHP_INT_MAX - 10);
        $small = Integer::from(5);
        $large = Integer::from(15);

        $result1 = $nearMax->saturatingAdd($small);
        $this->assertSame(\PHP_INT_MAX - 5, $result1->toInt());

        $result2 = $nearMax->saturatingAdd($large);
        $this->assertSame(\PHP_INT_MAX, $result2->toInt());
    }

    public function testEdgeCaseCheckedSubNearBoundary(): void
    {
        $nearMin = Integer::from(\PHP_INT_MIN + 10);
        $small = Integer::from(5);

        $result = $nearMin->checkedSub($small);

        $this->assertTrue($result->isOk());
        $this->assertSame(\PHP_INT_MIN + 5, $result->unwrap()->toInt());

        $large = Integer::from(15);
        $overflow = $nearMin->checkedSub($large);

        $this->assertTrue($overflow->isErr());
        $this->assertInstanceOf(IntegerOverflow::class, $overflow->unwrapErr());
    }

    public function testEdgeCaseSaturatingSubNearBoundary(): void
    {
        $nearMin = Integer::from(\PHP_INT_MIN + 10);
        $small = Integer::from(5);
        $large = Integer::from(15);

        $result1 = $nearMin->saturatingSub($small);
        $this->assertSame(\PHP_INT_MIN + 5, $result1->toInt());

        $result2 = $nearMin->saturatingSub($large);
        $this->assertSame(\PHP_INT_MIN, $result2->toInt());
    }

    public function testEdgeCaseClampWithInvertedBoundaries(): void
    {
        $this->expectException(\ValueError::class);

        Integer::from(15)->clamp(20, 10);
    }

    public function testEdgeCaseMapReturnsMaxInt(): void
    {
        $a = Integer::from(5);

        $result = $a->map(static fn() => \PHP_INT_MAX);

        $this->assertSame(\PHP_INT_MAX, $result->toInt());
    }

    public function testEdgeCaseMapReturnsMinInt(): void
    {
        $a = Integer::from(5);

        $result = $a->map(static fn() => \PHP_INT_MIN);

        $this->assertSame(\PHP_INT_MIN, $result->toInt());
    }

    public function testLogIsExactForIntegerBases(): void
    {
        foreach ([
            [243, 3, 5],
            [1_000_000_000_000_000_000, 10, 18],
            [\PHP_INT_MAX, 1e19, 0],
        ] as [$value, $base, $expected]) {
            $log = Integer::from($value)->log($base);

            $this->assertSame($expected, $log->unwrap()->toInt());
        }
    }

    public function testLog2AndLog10AreExactOnLargeValues(): void
    {
        $log2BelowPower = Integer::from((1 << 60) - 1)->log2();
        $log2OfPower = Integer::from(1 << 60)->log2();
        $log10Small = Integer::from(999)->log10();
        $log10Large = Integer::from(999_999_999_999_999_999)->log10();

        $this->assertSame(59, $log2BelowPower->unwrap()->toInt());
        $this->assertSame(60, $log2OfPower->unwrap()->toInt());
        $this->assertSame(2, $log10Small->unwrap()->toInt());
        $this->assertSame(17, $log10Large->unwrap()->toInt());
    }

    public function testSqrtIsExactOnLargeValues(): void
    {
        foreach ([
            [(1 << 62) - 1, 2_147_483_647],
            [\PHP_INT_MAX, 3_037_000_499],
            [0, 0],
            [3, 1],
        ] as [$value, $expected]) {
            $sqrt = Integer::from($value)->sqrt();

            $this->assertSame($expected, $sqrt->unwrap()->toInt());
        }
    }
}
