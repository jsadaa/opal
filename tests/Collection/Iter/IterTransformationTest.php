<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use Opal\Option\Option;
use PHPUnit\Framework\TestCase;

final class IterTransformationTest extends TestCase
{
    public function testMap(): void
    {
        $iter = Iter::of(1, 2, 3)->map(static fn(int $n): int => $n * 2);

        $this->assertSame([2, 4, 6], $iter->collect()->toArray());
    }

    public function testMapRunsOnlyWhenTheIterRuns(): void
    {
        $calls = 0;
        $iter = Iter::of(1, 2)->map(static function(int $n) use (&$calls): int {
            $calls++;

            return $n;
        });

        $this->assertSame(0, $calls);

        $iter->collect();

        $this->assertSame(2, $calls);
    }

    public function testFilter(): void
    {
        $iter = Iter::of(1, 2, 3, 4)->filter(static fn(int $n): bool => $n % 2 === 0);

        $this->assertSame([2, 4], $iter->collect()->toArray());
    }

    public function testFilterMap(): void
    {
        $iter = Iter::of(1, 2, 3, 4)->filterMap(
            static fn(int $n): Option => $n % 2 === 0 ? Option::some($n * 10) : Option::none(),
        );

        $this->assertSame([20, 40], $iter->collect()->toArray());
    }

    public function testFlatMap(): void
    {
        $iter = Iter::of(1, 2)->flatMap(static fn(int $n): array => [$n, $n * 10]);

        $this->assertSame([1, 10, 2, 20], $iter->collect()->toArray());
    }

    public function testFlatMapWithIters(): void
    {
        $iter = Iter::of(1, 2)->flatMap(static fn(int $n): Iter => Iter::of($n, $n));

        $this->assertSame([1, 1, 2, 2], $iter->collect()->toArray());
    }

    public function testFlatten(): void
    {
        $iter = Iter::of([1, 2], [], [3])->flatten();

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
    }

    public function testFlattenRemovesOneLevel(): void
    {
        $iter = Iter::of([[1]], [[2]])->flatten();

        $this->assertSame([[1], [2]], $iter->collect()->toArray());
    }

    public function testInspect(): void
    {
        $seen = [];
        $iter = Iter::of(1, 2)->inspect(static function(int $n) use (&$seen): void {
            $seen[] = $n;
        });

        $this->assertSame([1, 2], $iter->collect()->toArray());
        $this->assertSame([1, 2], $seen);
    }

    public function testElementsGoThroughTheWholeChainOneAtATime(): void
    {
        $log = [];
        $iter = Iter::of(1, 2)
            ->inspect(static function(int $n) use (&$log): void {
                $log[] = "in {$n}";
            })
            ->map(static fn(int $n): int => $n * 10)
            ->inspect(static function(int $n) use (&$log): void {
                $log[] = "out {$n}";
            });

        $iter->collect();

        $this->assertSame(['in 1', 'out 10', 'in 2', 'out 20'], $log);
    }
}
