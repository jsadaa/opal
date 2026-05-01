<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Integer\Unit;

use Opal\Type\Integer;
use Opal\Type\Integer\Exception\DivisionByZero;
use PHPUnit\Framework\TestCase;

final class IntegerBasicOperationsTest extends TestCase
{
    public function testAdd(): void
    {
        $a = Integer::of(5);
        $b = Integer::of(3);

        $result = $a->add($b);

        $this->assertSame(8, $result->toInt());
    }

    public function testAddWithNativeInt(): void
    {
        $a = Integer::of(5);

        $result = $a->add(3);

        $this->assertSame(8, $result->toInt());
    }

    public function testSub(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(7);

        $result = $a->sub($b);

        $this->assertSame(3, $result->toInt());
    }

    public function testSubWithNativeInt(): void
    {
        $a = Integer::of(10);

        $result = $a->sub(7);

        $this->assertSame(3, $result->toInt());
    }

    public function testMul(): void
    {
        $a = Integer::of(5);
        $b = Integer::of(4);

        $result = $a->mul($b);

        $this->assertSame(20, $result->toInt());
    }

    public function testMulWithNativeInt(): void
    {
        $a = Integer::of(5);

        $result = $a->mul(4);

        $this->assertSame(20, $result->toInt());
    }

    public function testDiv(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(2);

        $result = $a->div($b);

        $this->assertTrue($result->isOk());
        $this->assertSame(5, $result->unwrap()->toInt());
    }

    public function testDivWithNativeInt(): void
    {
        $a = Integer::of(10);

        $result = $a->div(2);

        $this->assertTrue($result->isOk());
        $this->assertSame(5, $result->unwrap()->toInt());
    }

    public function testDivByZero(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(0);

        $result = $a->div($b);

        $this->assertTrue($result->isErr());
        $error = $result->unwrapErr();
        $this->assertInstanceOf(DivisionByZero::class, $error);
        $this->assertSame('Division by zero', $error->getMessage());
    }

    public function testDivWithRounding(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(3);

        $result = $a->div($b);

        $this->assertTrue($result->isOk());
        $this->assertSame(3, $result->unwrap()->toInt(), 'Integer division should truncate toward zero');
    }

    public function testDivFloor(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(3);

        $result = $a->divFloor($b);

        $this->assertTrue($result->isOk());
        $this->assertSame(3, $result->unwrap()->toInt(), 'Floor division with positive numbers');

        $negativeA = Integer::of(-10);
        $resultNegative = $negativeA->divFloor($b);

        $this->assertTrue($resultNegative->isOk());
        $this->assertSame(-4, $resultNegative->unwrap()->toInt(), 'Floor division with negative dividend should round toward negative infinity');
    }

    public function testDivCeil(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(3);

        $result = $a->divCeil($b);

        $this->assertTrue($result->isOk());
        $this->assertSame(4, $result->unwrap()->toInt(), 'Ceiling division with positive numbers');

        $negativeA = Integer::of(-10);
        $resultNegative = $negativeA->divCeil($b);

        $this->assertTrue($resultNegative->isOk());
        $this->assertSame(-3, $resultNegative->unwrap()->toInt(), 'Ceiling division with negative dividend should round toward zero');
    }

    public function testAbs(): void
    {
        $positive = Integer::of(5);
        $negative = Integer::of(-5);
        $zero = Integer::of(0);

        $this->assertSame(5, $positive->abs()->unwrap()->toInt());
        $this->assertSame(5, $negative->abs()->unwrap()->toInt());
        $this->assertSame(0, $zero->abs()->unwrap()->toInt());
    }

    public function testAbsDiff(): void
    {
        $a = Integer::of(10);
        $b = Integer::of(15);
        $c = Integer::of(5);

        $this->assertSame(5, $a->absDiff($b)->unwrap()->toInt());
        $this->assertSame(5, $b->absDiff($a)->unwrap()->toInt());
        $this->assertSame(5, $a->absDiff(5)->unwrap()->toInt());
        $this->assertSame(5, $c->absDiff(10)->unwrap()->toInt());
    }

    public function testAbsDiffOverflow(): void
    {
        $max = Integer::of(\PHP_INT_MAX);
        $min = Integer::of(\PHP_INT_MIN);
        $zero = Integer::of(0);

        $this->assertTrue($max->absDiff($min)->isErr(), 'PHP_INT_MAX - PHP_INT_MIN exceeds PHP_INT_MAX');
        $this->assertTrue($min->absDiff($max)->isErr(), 'PHP_INT_MIN - PHP_INT_MAX exceeds PHP_INT_MAX');
        $this->assertTrue($zero->absDiff(\PHP_INT_MIN)->isErr(), 'abs(PHP_INT_MIN) is not representable');
    }

    public function testPow(): void
    {
        $base = Integer::of(2);

        $this->assertSame(1, $base->pow(0)->unwrap()->toInt());
        $this->assertSame(2, $base->pow(1)->unwrap()->toInt());
        $this->assertSame(4, $base->pow(2)->unwrap()->toInt());
        $this->assertSame(8, $base->pow(3)->unwrap()->toInt());
        $this->assertSame(8, $base->pow(Integer::of(3))->unwrap()->toInt());

        $this->assertTrue($base->pow(-1)->isErr(), 'Negative exponent should return an error');
    }

    public function testToFloat(): void
    {
        $this->assertSame(42.0, Integer::of(42)->toFloat());
        $this->assertSame(-7.0, Integer::of(-7)->toFloat());
        $this->assertSame(0.0, Integer::of(0)->toFloat());
    }

    public function testNot(): void
    {
        $a = Integer::of(0b1010);
        $this->assertSame(~0b1010, $a->not()->toInt());

        $zero = Integer::of(0);
        $this->assertSame(-1, $zero->not()->toInt());
    }
}
