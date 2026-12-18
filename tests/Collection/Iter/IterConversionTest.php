<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use Opal\Result\Result;
use PHPUnit\Framework\TestCase;

final class IterConversionTest extends TestCase
{
    use NaturalsTrait;

    public function testForeachGivesListKeys(): void
    {
        $iter = Iter::fromArray(['a' => 1, 'b' => 2]);

        $this->assertSame([0 => 1, 1 => 2], \iterator_to_array($iter));
    }

    public function testBreakingOutOfForeachClosesTheSource(): void
    {
        $closed = false;
        $iter = Iter::fromGenerator(static function() use (&$closed): \Generator {
            try {
                yield 1;
                yield 2;
            } finally {
                $closed = true;
            }
        });

        foreach ($iter as $value) {
            break;
        }

        $this->assertTrue($closed);
    }

    public function testTryCollectWithOnlyOks(): void
    {
        $result = Iter::of(Result::ok(1), Result::ok(2))->tryCollect();

        $this->assertSame([1, 2], $result->unwrap()->toArray());
    }

    public function testTryCollectReturnsTheFirstErr(): void
    {
        $first = new \RuntimeException('first');
        $second = new \RuntimeException('second');

        $result = Iter::of(Result::ok(1), Result::err($first), Result::err($second))->tryCollect();

        $this->assertSame($first, $result->unwrapErr());
    }

    public function testTryCollectStopsPullingAtTheFirstErr(): void
    {
        $pulled = 0;
        $error = new \RuntimeException('two');
        $iter = $this
            ->naturals($pulled)
            ->map(static fn(int $n): Result => $n === 2 ? Result::err($error) : Result::ok($n));

        $result = $iter->tryCollect();

        $this->assertSame($error, $result->unwrapErr());
        $this->assertSame(2, $pulled);
    }

    public function testTryCollectOfAnEmptyIter(): void
    {
        $result = Iter::new()->tryCollect();

        $this->assertSame([], $result->unwrap()->toArray());
    }
}
