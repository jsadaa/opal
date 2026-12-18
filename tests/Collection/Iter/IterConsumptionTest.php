<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use Opal\Option\Option;
use PHPUnit\Framework\TestCase;

final class IterConsumptionTest extends TestCase
{
    use NaturalsTrait;

    public function testFold(): void
    {
        $sum = Iter::of(1, 2, 3)->fold(static fn(int $carry, int $n): int => $carry + $n, 0);

        $this->assertSame(6, $sum);
    }

    public function testFoldOfAnEmptyIter(): void
    {
        $sum = Iter::new()->fold(static fn(int $carry, int $n): int => $carry + $n, 10);

        $this->assertSame(10, $sum);
    }

    public function testForEach(): void
    {
        $seen = [];

        Iter::of(1, 2, 3)->forEach(static function(int $n) use (&$seen): void {
            $seen[] = $n;
        });

        $this->assertSame([1, 2, 3], $seen);
    }

    public function testFind(): void
    {
        $iter = Iter::of(1, 2, 3, 4);

        $found = $iter->find(static fn(int $n): bool => $n > 2);
        $missing = $iter->find(static fn(int $n): bool => $n > 9);

        $this->assertSame(3, $found->unwrap());
        $this->assertTrue($missing->isNone());
    }

    public function testFindStopsPullingAtTheMatch(): void
    {
        $pulled = 0;

        $this->naturals($pulled)->find(static fn(int $n): bool => $n === 3);

        $this->assertSame(3, $pulled);
    }

    public function testFindMap(): void
    {
        $iter = Iter::of(1, 2, 3, 4);

        $found = $iter->findMap(static fn(int $n): Option => $n > 2 ? Option::some($n * 10) : Option::none());
        $missing = $iter->findMap(static fn(int $n): Option => Option::none());

        $this->assertSame(30, $found->unwrap());
        $this->assertTrue($missing->isNone());
    }

    public function testAny(): void
    {
        $iter = Iter::of(1, 2, 3);

        $this->assertTrue($iter->any(static fn(int $n): bool => $n === 2));
        $this->assertFalse($iter->any(static fn(int $n): bool => $n > 3));
    }

    public function testAnyStopsPullingAtTheFirstMatch(): void
    {
        $pulled = 0;

        $this->naturals($pulled)->any(static fn(int $n): bool => $n === 2);

        $this->assertSame(2, $pulled);
    }

    public function testAll(): void
    {
        $iter = Iter::of(1, 2, 3);

        $this->assertTrue($iter->all(static fn(int $n): bool => $n > 0));
        $this->assertFalse($iter->all(static fn(int $n): bool => $n < 3));
    }

    public function testAllStopsPullingAtTheFirstFailure(): void
    {
        $pulled = 0;

        $this->naturals($pulled)->all(static fn(int $n): bool => $n < 3);

        $this->assertSame(3, $pulled);
    }

    public function testAnyAndAllOfAnEmptyIter(): void
    {
        $iter = Iter::new();

        $this->assertFalse($iter->any(static fn(int $n): bool => true));
        $this->assertTrue($iter->all(static fn(int $n): bool => false));
    }

    public function testFirst(): void
    {
        $first = Iter::of(1, 2)->first();
        $none = Iter::new()->first();

        $this->assertSame(1, $first->unwrap());
        $this->assertTrue($none->isNone());
    }

    public function testFirstPullsOneElement(): void
    {
        $pulled = 0;

        $this->naturals($pulled)->first();

        $this->assertSame(1, $pulled);
    }

    public function testLast(): void
    {
        $last = Iter::of(1, 2, 3)->last();
        $none = Iter::new()->last();

        $this->assertSame(3, $last->unwrap());
        $this->assertTrue($none->isNone());
    }

    public function testLastKeepsANullElement(): void
    {
        $last = Iter::of(1, null)->last();

        $this->assertTrue($last->isSome());
        $this->assertNull($last->unwrap());
    }

    public function testCount(): void
    {
        $this->assertSame(3, Iter::of(1, 2, 3)->count());
        $this->assertSame(0, Iter::new()->count());
    }
}
