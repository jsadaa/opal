<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Integer\Unit;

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
        $this->assertNotSame($a, $result, 'Even adding zero should return a new instance');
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
        $this->assertNotSame($a, $result, 'Even multiplying by one should return a new instance');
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

        $this->assertEquals(\PHP_INT_MIN, $result->unwrap()->toInt(), 'Dividing INT_MIN by -1 should wrap to INT_MIN');
    }

    public function testDivKeepsPrecisionOnLargeValues(): void
    {
        $this->assertSame(4_611_686_018_427_387_903, Integer::from(\PHP_INT_MAX)->div(2)->unwrap()->toInt());
        $this->assertSame(-3, Integer::from(-7)->div(2)->unwrap()->toInt());
    }

    public function testDivFloorKeepsPrecisionOnLargeValues(): void
    {
        $this->assertSame(4_611_686_018_427_387_903, Integer::from(\PHP_INT_MAX)->divFloor(2)->unwrap()->toInt());
        $this->assertSame(-4, Integer::from(-7)->divFloor(2)->unwrap()->toInt());
        $this->assertSame(-4, Integer::from(7)->divFloor(-2)->unwrap()->toInt());
        $this->assertSame(\PHP_INT_MIN, Integer::from(\PHP_INT_MIN)->divFloor(-1)->unwrap()->toInt());
    }

    public function testDivCeilKeepsPrecisionOnLargeValues(): void
    {
        $this->assertSame(4_611_686_018_427_387_903, Integer::from(\PHP_INT_MAX - 1)->divCeil(2)->unwrap()->toInt());
        $this->assertSame(4_611_686_018_427_387_904, Integer::from(\PHP_INT_MAX)->divCeil(2)->unwrap()->toInt());
        $this->assertSame(-3, Integer::from(-7)->divCeil(2)->unwrap()->toInt());
        $this->assertSame(\PHP_INT_MIN, Integer::from(\PHP_INT_MIN)->divCeil(-1)->unwrap()->toInt());
    }

    public function testEdgeCaseAbsOfMinInt(): void
    {
        $min = Integer::from(\PHP_INT_MIN);

        // abs(INT_MIN) overflows because |INT_MIN| > INT_MAX, so we expect Err
        $result = $min->abs();

        $this->assertTrue($result->isErr(), 'abs(INT_MIN) should return Err(IntegerOverflow)');
    }

    public function testEdgeCasePowWithNegativeBase(): void
    {
        $negative = Integer::from(-2);

        $pow2 = $negative->pow(2)->unwrap();
        $pow3 = $negative->pow(3)->unwrap();

        $this->assertSame(4, $pow2->toInt(), '(-2)^2 should be 4');
        $this->assertSame(-8, $pow3->toInt(), '(-2)^3 should be -8');
    }

    public function testEdgeCasePowWithZeroBase(): void
    {
        $zero = Integer::from(0);

        $pow0 = $zero->pow(0)->unwrap();
        $pow1 = $zero->pow(1)->unwrap();
        $pow2 = $zero->pow(2)->unwrap();

        $this->assertSame(1, $pow0->toInt(), '0^0 should be 1 (mathematical convention)');
        $this->assertSame(0, $pow1->toInt(), '0^1 should be 0');
        $this->assertSame(0, $pow2->toInt(), '0^2 should be 0');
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
        $this->assertSame(\PHP_INT_MAX, $result2->toInt(), 'Should saturate at PHP_INT_MAX');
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
        $this->assertSame(\PHP_INT_MIN, $result2->toInt(), 'Should saturate at PHP_INT_MIN');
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
        $this->assertSame(5, Integer::from(243)->log(3)->unwrap()->toInt());
        $this->assertSame(18, Integer::from(1_000_000_000_000_000_000)->log(10)->unwrap()->toInt());
        $this->assertSame(0, Integer::from(\PHP_INT_MAX)->log(1e19)->unwrap()->toInt());
    }

    public function testLog2AndLog10AreExactOnLargeValues(): void
    {
        $this->assertSame(59, Integer::from((1 << 60) - 1)->log2()->unwrap()->toInt());
        $this->assertSame(60, Integer::from(1 << 60)->log2()->unwrap()->toInt());
        $this->assertSame(2, Integer::from(999)->log10()->unwrap()->toInt());
        $this->assertSame(17, Integer::from(999_999_999_999_999_999)->log10()->unwrap()->toInt());
    }

    public function testSqrtIsExactOnLargeValues(): void
    {
        $this->assertSame(2_147_483_647, Integer::from((1 << 62) - 1)->sqrt()->unwrap()->toInt());
        $this->assertSame(3_037_000_499, Integer::from(\PHP_INT_MAX)->sqrt()->unwrap()->toInt());
        $this->assertSame(0, Integer::from(0)->sqrt()->unwrap()->toInt());
        $this->assertSame(1, Integer::from(3)->sqrt()->unwrap()->toInt());
    }
}
