<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use Opal\Option\Option;
use PHPUnit\Framework\TestCase;

final class IterCreationTest extends TestCase
{
    public function testNewIsEmpty(): void
    {
        $iter = Iter::new();

        $this->assertSame([], $iter->collect()->toArray());
    }

    public function testOf(): void
    {
        $iter = Iter::of(1, 2, 3);

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
    }

    public function testOfWithoutElements(): void
    {
        $iter = Iter::of();

        $this->assertSame([], $iter->collect()->toArray());
    }

    public function testFromArrayDropsTheKeys(): void
    {
        $iter = Iter::fromArray(['a' => 1, 'b' => 2]);

        $this->assertSame([1, 2], $iter->collect()->toArray());
    }

    public function testFromGenerator(): void
    {
        $iter = Iter::fromGenerator(static function(): \Generator {
            yield 1;
            yield 2;
        });

        $this->assertSame([1, 2], $iter->collect()->toArray());
    }

    public function testFromGeneratorCallsTheFactoryAtEachRun(): void
    {
        $runs = 0;
        $iter = Iter::fromGenerator(static function() use (&$runs): \Generator {
            $runs++;
            yield $runs;
        });

        $this->assertSame(0, $runs);

        $first = $iter->collect();
        $second = $iter->collect();

        $this->assertSame([1], $first->toArray());
        $this->assertSame([2], $second->toArray());
    }

    public function testRange(): void
    {
        $iter = Iter::range(0, 4);

        $this->assertSame([0, 1, 2, 3], $iter->collect()->toArray());
    }

    public function testRangeWithAStep(): void
    {
        $iter = Iter::range(0, 10, 3);

        $this->assertSame([0, 3, 6, 9], $iter->collect()->toArray());
    }

    public function testRangeIsEmptyWhenStartReachesEnd(): void
    {
        $equal = Iter::range(3, 3);
        $reversed = Iter::range(5, 1);

        $this->assertSame([], $equal->collect()->toArray());
        $this->assertSame([], $reversed->collect()->toArray());
    }

    public function testRangeEndsNearPhpIntMax(): void
    {
        $byOne = Iter::range(\PHP_INT_MAX - 2, \PHP_INT_MAX);
        $pastTheMax = Iter::range(\PHP_INT_MAX - 1, \PHP_INT_MAX, 10);

        $this->assertSame([\PHP_INT_MAX - 2, \PHP_INT_MAX - 1], $byOne->collect()->toArray());
        $this->assertSame([\PHP_INT_MAX - 1], $pastTheMax->collect()->toArray());
    }

    public function testRepeat(): void
    {
        $iter = Iter::repeat('a')->take(3);

        $this->assertSame(['a', 'a', 'a'], $iter->collect()->toArray());
    }

    public function testSuccessors(): void
    {
        $iter = Iter::successors(
            static fn(int $n): Option => $n < 100 ? Option::some($n * 2) : Option::none(),
            1,
        );

        $this->assertSame([1, 2, 4, 8, 16, 32, 64, 128], $iter->collect()->toArray());
    }

    public function testSuccessorsCallsNextOnlyWhenTheNextElementIsPulled(): void
    {
        $calls = 0;
        $iter = Iter::successors(static function(int $n) use (&$calls): Option {
            $calls++;

            return Option::some($n + 1);
        }, 1);
        $taken = $iter->take(3);

        $this->assertSame([1, 2, 3], $taken->collect()->toArray());
        $this->assertSame(2, $calls);
    }
}
