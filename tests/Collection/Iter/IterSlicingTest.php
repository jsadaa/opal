<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use PHPUnit\Framework\TestCase;

final class IterSlicingTest extends TestCase
{
    public function testTake(): void
    {
        $iter = Iter::of(1, 2, 3, 4)->take(2);

        $this->assertSame([1, 2], $iter->collect()->toArray());
    }

    public function testTakeMoreThanAvailable(): void
    {
        $iter = Iter::of(1, 2, 3)->take(10);

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
    }

    public function testTakeZeroDoesNotRunTheSource(): void
    {
        $runs = 0;
        $iter = Iter::fromGenerator(static function() use (&$runs): \Generator {
            $runs++;
            yield 1;
        });
        $none = $iter->take(0);

        $this->assertSame([], $none->collect()->toArray());
        $this->assertSame(0, $runs);
    }

    public function testTakeStopsPullingFromTheSource(): void
    {
        $pulled = 0;
        $iter = $this->naturals($pulled)->take(3);

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
        $this->assertSame(3, $pulled);
    }

    public function testSkip(): void
    {
        $iter = Iter::of(1, 2, 3, 4)->skip(2);

        $this->assertSame([3, 4], $iter->collect()->toArray());
    }

    public function testSkipMoreThanAvailable(): void
    {
        $iter = Iter::of(1, 2, 3)->skip(10);

        $this->assertSame([], $iter->collect()->toArray());
    }

    public function testTakeWhile(): void
    {
        $iter = Iter::of(1, 2, 5, 1)->takeWhile(static fn(int $n): bool => $n < 3);

        $this->assertSame([1, 2], $iter->collect()->toArray());
    }

    public function testTakeWhileStopsPullingAtTheFirstFailure(): void
    {
        $pulled = 0;
        $iter = $this->naturals($pulled)->takeWhile(static fn(int $n): bool => $n < 3);

        $this->assertSame([1, 2], $iter->collect()->toArray());
        $this->assertSame(3, $pulled);
    }

    public function testSkipWhile(): void
    {
        $iter = Iter::of(1, 2, 5, 1)->skipWhile(static fn(int $n): bool => $n < 3);

        $this->assertSame([5, 1], $iter->collect()->toArray());
    }

    /** @return Iter<int> */
    private function naturals(int &$pulled): Iter
    {
        return Iter::fromGenerator(static function() use (&$pulled): \Generator {
            for ($n = 1;; $n++) {
                $pulled++;
                yield $n;
            }
        });
    }
}
