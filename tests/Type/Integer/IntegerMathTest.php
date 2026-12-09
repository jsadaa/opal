<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Integer;

use Opal\Type\Integer;
use PHPUnit\Framework\TestCase;

final class IntegerMathTest extends TestCase
{
    public function testLog(): void
    {
        $a = Integer::from(100);

        $log = $a->log()->unwrap();
        $this->assertSame(4, $log->toInt());

        $log2 = $a->log(2)->unwrap();
        $this->assertSame(6, $log2->toInt());

        $log10 = $a->log(10)->unwrap();
        $this->assertSame(2, $log10->toInt());

        $logOfZero = Integer::from(0)->log();
        $logOfNegative = Integer::from(-1)->log();
        $logBaseZero = Integer::from(10)->log(0);
        $logBaseOne = Integer::from(10)->log(1);

        $this->assertTrue($logOfZero->isErr());
        $this->assertTrue($logOfNegative->isErr());
        $this->assertTrue($logBaseZero->isErr());
        $this->assertTrue($logBaseOne->isErr());
    }

    public function testLog2(): void
    {
        $a = Integer::from(8);
        $log2 = $a->log2()->unwrap();
        $this->assertSame(3, $log2->toInt());

        $b = Integer::from(9);
        $log2b = $b->log2()->unwrap();
        $this->assertSame(3, $log2b->toInt());

        $log2OfZero = Integer::from(0)->log2();
        $log2OfNegative = Integer::from(-1)->log2();

        $this->assertTrue($log2OfZero->isErr());
        $this->assertTrue($log2OfNegative->isErr());
    }

    public function testLog10(): void
    {
        $a = Integer::from(1000);
        $log10 = $a->log10()->unwrap();
        $this->assertSame(3, $log10->toInt());

        $b = Integer::from(999);
        $log10b = $b->log10()->unwrap();
        $this->assertSame(2, $log10b->toInt());

        $log10OfZero = Integer::from(0)->log10();
        $log10OfNegative = Integer::from(-1)->log10();

        $this->assertTrue($log10OfZero->isErr());
        $this->assertTrue($log10OfNegative->isErr());
    }

    public function testSqrt(): void
    {
        $a = Integer::from(16);
        $sqrt = $a->sqrt()->unwrap();
        $this->assertSame(4, $sqrt->toInt());

        $b = Integer::from(10);
        $sqrtb = $b->sqrt()->unwrap();
        $this->assertSame(3, $sqrtb->toInt());

        $sqrtOfNegative = Integer::from(-4)->sqrt();
        $this->assertTrue($sqrtOfNegative->isErr());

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
