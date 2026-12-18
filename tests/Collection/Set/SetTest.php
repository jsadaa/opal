<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Set;

use Opal\Collection\Sequence;
use Opal\Collection\Set;
use Opal\Option\Option;
use PHPUnit\Framework\TestCase;

class SetTest extends TestCase
{
    public function testCreation(): void
    {
        $set = Set::of(1, 2, 3);
        $this->assertEquals(3, $set->size());
        $this->assertTrue($set->contains(1));
        $this->assertFalse($set->contains(4));
    }

    public function testUniqueness(): void
    {
        $set = Set::of(1, 1, 2);
        $this->assertEquals(2, $set->size());
    }

    public function testAddAndRemove(): void
    {
        $set = Set::of(1);
        $set = $set->add(2);
        $this->assertTrue($set->contains(2));
        $this->assertEquals(2, $set->size());

        $set = $set->remove(1);
        $this->assertFalse($set->contains(1));
        $this->assertEquals(1, $set->size());
    }

    public function testOperations(): void
    {
        $set1 = Set::of(1, 2, 3);
        $set2 = Set::of(3, 4, 5);

        $intersection = $set1->intersection($set2);
        $this->assertEquals(1, $intersection->size());
        $this->assertTrue($intersection->contains(3));

        $difference = $set1->difference($set2); // 1, 2
        $this->assertEquals(2, $difference->size());
        $this->assertTrue($difference->contains(1));
        $this->assertFalse($difference->contains(3));

        $isDisjoint = $set1->isDisjoint(Set::of(4, 5));
        $this->assertTrue($isDisjoint);
    }

    public function testClear(): void
    {
        $set = Set::of(1, 2, 3)->clear();
        $this->assertTrue($set->isEmpty());
        $this->assertEquals(0, $set->size());
    }

    public function testIsEmpty(): void
    {
        $this->assertTrue(Set::of()->isEmpty());
        $this->assertFalse(Set::of(1)->isEmpty());
    }

    public function testEq(): void
    {
        $this->assertTrue(Set::of(1, 2, 3)->eq(Set::of(3, 2, 1)));
        $this->assertFalse(Set::of(1, 2)->eq(Set::of(1, 2, 3)));
        $this->assertFalse(Set::of(1, 2, 3)->eq(Set::of(1, 2, 4)));
        $this->assertTrue(Set::of()->eq(Set::of()));
    }

    public function testIsSubset(): void
    {
        $this->assertTrue(Set::of(1, 2)->isSubset(Set::of(1, 2, 3)));
        $this->assertTrue(Set::of()->isSubset(Set::of(1)));
        $this->assertFalse(Set::of(1, 4)->isSubset(Set::of(1, 2, 3)));
        $this->assertTrue(Set::of(1, 2, 3)->isSubset(Set::of(1, 2, 3)));
    }

    public function testIsSuperset(): void
    {
        $this->assertTrue(Set::of(1, 2, 3)->isSuperset(Set::of(1, 2)));
        $this->assertFalse(Set::of(1, 2)->isSuperset(Set::of(1, 2, 3)));
        $this->assertTrue(Set::of(1)->isSuperset(Set::of()));
    }

    public function testAppend(): void
    {
        $merged = Set::of(1, 2)->append(Set::of(2, 3));
        $this->assertEquals(3, $merged->size());
        $this->assertTrue($merged->contains(1));
        $this->assertTrue($merged->contains(3));
    }

    public function testMap(): void
    {
        $set = Set::of(1, 2, 3)->map(static fn(int $n): int => $n * 2);
        $this->assertEquals(3, $set->size());
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(4));
        $this->assertTrue($set->contains(6));
    }

    public function testMapDeduplicates(): void
    {
        $set = Set::of(1, 2, 3)->map(static fn(int $n): int => 0);
        $this->assertEquals(1, $set->size());
    }

    public function testFlatMap(): void
    {
        $set = Set::of(1, 2)->flatMap(static fn(int $n): array => [$n, $n * 10]);
        $this->assertEquals(4, $set->size());
        $this->assertTrue($set->contains(1));
        $this->assertTrue($set->contains(10));
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(20));
    }

    public function testFilter(): void
    {
        $set = Set::of(1, 2, 3, 4)->filter(static fn(int $n): bool => $n % 2 === 0);
        $this->assertEquals(2, $set->size());
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(4));
        $this->assertFalse($set->contains(1));
    }

    public function testAny(): void
    {
        $this->assertTrue(Set::of(1, 2, 3)->any(static fn(int $n): bool => $n > 2));
        $this->assertFalse(Set::of(1, 2, 3)->any(static fn(int $n): bool => $n > 5));
        $this->assertFalse(Set::of()->any(static fn(mixed $n): bool => true));
    }

    public function testAll(): void
    {
        $this->assertTrue(Set::of(2, 4, 6)->all(static fn(int $n): bool => $n % 2 === 0));
        $this->assertFalse(Set::of(2, 3, 6)->all(static fn(int $n): bool => $n % 2 === 0));
        $this->assertTrue(Set::of()->all(static fn(mixed $n): bool => false));
    }

    public function testFilterMap(): void
    {
        $set = Set::of(1, 2, 3, 4)->filterMap(
            static fn(int $n): Option => $n % 2 === 0 ? Option::some($n * 10) : Option::none(),
        );
        $this->assertEquals(2, $set->size());
        $this->assertTrue($set->contains(20));
        $this->assertTrue($set->contains(40));
    }

    public function testFold(): void
    {
        $sum = Set::of(1, 2, 3)->fold(static fn(int $acc, int $val): int => $acc + $val, 0);
        $this->assertEquals(6, $sum);
    }

    public function testFoldEmpty(): void
    {
        $result = Set::of()->fold(static fn(int $acc, mixed $val): int => $acc + 1, 0);
        $this->assertEquals(0, $result);
    }

    public function testFlatten(): void
    {
        $set = Set::of([1, 2], [2, 3])->flatten();
        $this->assertEquals(3, $set->size());
        $this->assertTrue($set->contains(1));
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(3));
    }

    public function testForEach(): void
    {
        $collected = [];
        Set::of(1, 2, 3)->forEach(static function(int $n) use (&$collected): void {
            $collected[] = $n;
        });
        \sort($collected);
        $this->assertEquals([1, 2, 3], $collected);
    }

    public function testToArray(): void
    {
        $array = Set::of(3, 1, 2)->toArray();
        \sort($array);
        $this->assertEquals([1, 2, 3], $array);
    }

    public function testToSequence(): void
    {
        $seq = Set::of(1, 2, 3)->toSequence();
        $this->assertInstanceOf(Sequence::class, $seq);
        $this->assertEquals(3, $seq->size());
    }

    public function testFromArray(): void
    {
        $set = Set::fromArray([1, 2, 2, 3]);
        $this->assertEquals(3, $set->size());
        $this->assertTrue($set->contains(1));
        $this->assertTrue($set->contains(2));
        $this->assertTrue($set->contains(3));
    }

    public function testFromArrayEmpty(): void
    {
        $set = Set::fromArray([]);
        $this->assertTrue($set->isEmpty());
    }

    public function testIteratesInInsertionOrder(): void
    {
        $set = Set::of(3, 1, 2)
            ->add(1)
            ->add(0);

        $this->assertSame([3, 1, 2, 0], $set->toArray());
    }

    public function testToIter(): void
    {
        $iter = Set::of(3, 1, 2)->toIter();

        $this->assertSame([3, 1, 2], $iter->collect()->toArray());
    }
}
