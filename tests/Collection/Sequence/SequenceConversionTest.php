<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Sequence;

use Opal\Collection\Sequence;
use Opal\Collection\Set;
use PHPUnit\Framework\TestCase;

final class SequenceConversionTest extends TestCase
{
    public function testToListWithIntegers(): void
    {
        $seq = Sequence::of(1, 2, 3);

        $this->assertSame([1, 2, 3], $seq->toArray());
    }

    public function testToListWithStrings(): void
    {
        $seq = Sequence::of('a', 'b', 'c');

        $this->assertSame(['a', 'b', 'c'], $seq->toArray());
    }

    public function testToListWithObjects(): void
    {
        $obj1 = new \stdClass();
        $obj2 = new \stdClass();

        $seq = Sequence::of($obj1, $obj2);

        $this->assertSame([$obj1, $obj2], $seq->toArray());
    }

    public function testToListWithEmptySequence(): void
    {
        $seq = Sequence::new();

        $this->assertSame([], $seq->toArray());
    }

    public function testToListAfterModification(): void
    {
        $seq = Sequence::of(1, 2);
        $newSequence = $seq->add(3);

        $this->assertSame([1, 2, 3], $newSequence->toArray());
    }

    public function testFromArray(): void
    {
        $seq = Sequence::fromArray([10, 20, 30]);
        $this->assertSame(3, $seq->size());
        $this->assertSame([10, 20, 30], $seq->toArray());
    }

    public function testFromArrayEmpty(): void
    {
        $seq = Sequence::fromArray([]);
        $this->assertTrue($seq->isEmpty());
    }

    public function testToSet(): void
    {
        $seq = Sequence::of(1, 2, 2, 3, 3);
        $set = $seq->toSet();
        $this->assertInstanceOf(Set::class, $set);
        $this->assertEquals(3, $set->size());
        $this->assertTrue($set->contains(1));
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(3));
    }

    public function testToSetEmpty(): void
    {
        $set = Sequence::new()->toSet();
        $this->assertTrue($set->isEmpty());
    }

    public function testToIter(): void
    {
        $iter = Sequence::of(1, 2, 3)->toIter();

        $this->assertSame([1, 2, 3], $iter->collect()->toArray());
    }
}
