<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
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
}
