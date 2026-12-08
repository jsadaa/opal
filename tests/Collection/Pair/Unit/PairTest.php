<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Pair\Unit;

use Opal\Collection\Pair;
use PHPUnit\Framework\TestCase;

final class PairTest extends TestCase
{
    public function testOfCreatesAPair(): void
    {
        $pair = Pair::of(1, 'hello');

        $this->assertSame(1, $pair->first());
        $this->assertSame('hello', $pair->second());
    }

    public function testPairWithDifferentTypes(): void
    {
        $pair = Pair::of('key', 42.5);

        $this->assertSame('key', $pair->first());
        $this->assertSame(42.5, $pair->second());
    }

    public function testPairWithNullValues(): void
    {
        $pair = Pair::of(null, null);

        $this->assertNull($pair->first());
        $this->assertNull($pair->second());
    }

    public function testPairWithObjects(): void
    {
        $obj1 = new \stdClass();
        $obj2 = new \stdClass();

        $pair = Pair::of($obj1, $obj2);

        $this->assertSame($obj1, $pair->first());
        $this->assertSame($obj2, $pair->second());
    }

    public function testPairWithBooleanValues(): void
    {
        $pair = Pair::of(true, false);

        $this->assertTrue($pair->first());
        $this->assertFalse($pair->second());
    }

    public function testPairWithArrayValues(): void
    {
        $pair = Pair::of([1, 2, 3], ['a' => 'b']);

        $this->assertSame([1, 2, 3], $pair->first());
        $this->assertSame(['a' => 'b'], $pair->second());
    }

    public function testPairWithNestedPair(): void
    {
        $inner = Pair::of(1, 2);
        $outer = Pair::of($inner, 'value');

        $this->assertSame($inner, $outer->first());
        $this->assertSame(1, $outer->first()->first());
        $this->assertSame(2, $outer->first()->second());
    }
}
