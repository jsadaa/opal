<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Integer\Unit;

use Opal\Type\Integer;
use PHPUnit\Framework\TestCase;

final class IntegerMathTest extends TestCase
{
    public function testLog(): void
    {
        $a = Integer::from(100);

        $log = $a->log()->unwrap();
        $this->assertSame(4, $log->toInt(), 'floor(log(100)) should be 4');

        $log2 = $a->log(2)->unwrap();
        $this->assertSame(6, $log2->toInt(), 'floor(log2(100)) should be 6');

        $log10 = $a->log(10)->unwrap();
        $this->assertSame(2, $log10->toInt(), 'floor(log10(100)) should be 2');

        $this->assertTrue(Integer::from(0)->log()->isErr(), 'log(0) should return an error');
        $this->assertTrue(Integer::from(-1)->log()->isErr(), 'log(-1) should return an error');
        $this->assertTrue(Integer::from(10)->log(0)->isErr(), 'log with base 0 should return an error');
        $this->assertTrue(Integer::from(10)->log(1)->isErr(), 'log with base 1 should return an error');
    }

    public function testLog2(): void
    {
        $a = Integer::from(8);
        $log2 = $a->log2()->unwrap();
        $this->assertSame(3, $log2->toInt(), 'log2(8) should be 3');

        $b = Integer::from(9);
        $log2b = $b->log2()->unwrap();
        $this->assertSame(3, $log2b->toInt(), 'floor(log2(9)) should be 3');

        $this->assertTrue(Integer::from(0)->log2()->isErr(), 'log2(0) should return an error');
        $this->assertTrue(Integer::from(-1)->log2()->isErr(), 'log2(-1) should return an error');
    }

    public function testLog10(): void
    {
        $a = Integer::from(1000);
        $log10 = $a->log10()->unwrap();
        $this->assertSame(3, $log10->toInt(), 'log10(1000) should be 3');

        $b = Integer::from(999);
        $log10b = $b->log10()->unwrap();
        $this->assertSame(2, $log10b->toInt(), 'floor(log10(999)) should be 2');

        $this->assertTrue(Integer::from(0)->log10()->isErr(), 'log10(0) should return an error');
        $this->assertTrue(Integer::from(-1)->log10()->isErr(), 'log10(-1) should return an error');
    }

    public function testSqrt(): void
    {
        $a = Integer::from(16);
        $sqrt = $a->sqrt()->unwrap();
        $this->assertSame(4, $sqrt->toInt());

        $b = Integer::from(10);
        $sqrtb = $b->sqrt()->unwrap();
        $this->assertSame(3, $sqrtb->toInt(), 'floor(sqrt(10)) should be 3');

        $this->assertTrue(Integer::from(-4)->sqrt()->isErr(), 'sqrt of negative number should return an error');

        $zero = Integer::from(0);
        $sqrtZero = $zero->sqrt()->unwrap();
        $this->assertSame(0, $sqrtZero->toInt());
    }

    public function testMap(): void
    {
        $a = Integer::from(5);

        $doubled = $a->map(static fn($x) => $x * 2);
        $this->assertSame(10, $doubled->toInt());

        $squared = $a->map(static fn($x) => $x * $x);
        $this->assertSame(25, $squared->toInt());

        $negated = $a->map(static fn($x) => -$x);
        $this->assertSame(-5, $negated->toInt());

        $incremented = $a->map(static fn($x) => $x + 1);
        $this->assertSame(6, $incremented->toInt());

        $complex = $a->map(static fn($x) => ($x * 2) + 3);
        $this->assertSame(13, $complex->toInt());
    }
}
