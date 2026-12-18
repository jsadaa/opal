<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use Opal\Collection\Pair;
use Opal\Collection\Sequence;
use PHPUnit\Framework\TestCase;

final class IterCombinationTest extends TestCase
{
    public function testChunk(): void
    {
        $iter = Iter::of(1, 2, 3, 4, 5)->chunk(2);

        $this->assertSame([[1, 2], [3, 4], [5]], $this->chunksToArrays($iter));
    }

    public function testChunkWithAnExactMultiple(): void
    {
        $iter = Iter::of(1, 2, 3, 4)->chunk(2);

        $this->assertSame([[1, 2], [3, 4]], $this->chunksToArrays($iter));
    }

    public function testChunkOfAnEmptyIter(): void
    {
        $iter = Iter::new()->chunk(3);

        $this->assertSame([], $this->chunksToArrays($iter));
    }

    public function testChunkPullsOnlyWhatTheTakenChunksNeed(): void
    {
        $pulled = 0;
        $iter = $this
            ->naturals($pulled)
            ->chunk(2)
            ->take(2);

        $this->assertSame([[1, 2], [3, 4]], $this->chunksToArrays($iter));
        $this->assertSame(4, $pulled);
    }

    public function testZip(): void
    {
        $iter = Iter::of(1, 2, 3)->zip(Iter::of('a', 'b'));

        $this->assertSame([[1, 'a'], [2, 'b']], $this->pairsToArrays($iter));
    }

    public function testZipWithALongerOther(): void
    {
        $iter = Iter::of(1)->zip(Iter::of('a', 'b'));

        $this->assertSame([[1, 'a']], $this->pairsToArrays($iter));
    }

    public function testZipWithAnInfiniteIter(): void
    {
        $pulled = 0;
        $iter = $this->naturals($pulled)->zip(Iter::of('a', 'b'));

        $this->assertSame([[1, 'a'], [2, 'b']], $this->pairsToArrays($iter));
    }

    public function testAppend(): void
    {
        $iter = Iter::of(1, 2)->append(Iter::of(3));

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
    }

    public function testAppendRunsTheOtherOnlyWhenNeeded(): void
    {
        $runs = 0;
        $other = Iter::fromGenerator(static function() use (&$runs): \Generator {
            $runs++;
            yield 3;
        });
        $iter = Iter::of(1, 2)
            ->append($other)
            ->take(2);

        $this->assertSame([1, 2], $iter->collect()->toArray());
        $this->assertSame(0, $runs);
    }

    /**
     * @param Iter<Sequence<int>> $chunks
     * @return list<list<int>>
     */
    private function chunksToArrays(Iter $chunks): array
    {
        $arrays = $chunks
            ->map(static fn(Sequence $chunk): array => $chunk->toArray())
            ->collect();

        return $arrays->toArray();
    }

    /**
     * @param Iter<Pair<int, string>> $pairs
     * @return list<array{int, string}>
     */
    private function pairsToArrays(Iter $pairs): array
    {
        $arrays = $pairs
            ->map(static fn(Pair $pair): array => [$pair->first(), $pair->second()])
            ->collect();

        return $arrays->toArray();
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
