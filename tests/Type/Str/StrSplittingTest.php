<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

use Opal\Collection\Pair;
use Opal\Collection\Sequence;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrSplittingTest extends TestCase
{
    public function testSplitWithSimpleDelimiter(): void
    {
        $str = Str::from('apple,banana,cherry');
        $parts = $str->split(',');

        $this->assertInstanceOf(Sequence::class, $parts);
        $this->assertSame(3, $parts->size());

        $this->assertInstanceOf(Str::class, $parts->get(0)->unwrapOr(null));

        foreach (['apple', 'banana', 'cherry'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitWithUtf8Delimiter(): void
    {
        $str = Str::from('apple😀banana😀cherry');
        $parts = $str->split('😀');

        $this->assertSame(3, $parts->size());

        foreach (['apple', 'banana', 'cherry'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitWithNonExistentDelimiter(): void
    {
        $str = Str::from('Hello world');
        $parts = $str->split(',');

        $this->assertSame(1, $parts->size());

        $first = $parts->get(0)->unwrapOr(null);

        $this->assertSame('Hello world', $first->toString());
    }

    public function testSplitWithEmptyString(): void
    {
        $str = Str::new();
        $parts = $str->split(',');

        $this->assertTrue($parts->isEmpty());
    }

    public function testSplitWithEmptyDelimiter(): void
    {
        $str = Str::from('Hello');

        $parts = $str->split('');

        $this->assertSame(5, $parts->size());

        foreach (['H', 'e', 'l', 'l', 'o'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitAtWithValidIndex(): void
    {
        $str = Str::from('Hello world');
        $parts = $str->splitAt(5);

        $this->assertInstanceOf(Pair::class, $parts);

        $this->assertInstanceOf(Str::class, $parts->first());
        $this->assertInstanceOf(Str::class, $parts->second());
        $this->assertSame('Hello', $parts->first()->toString());
        $this->assertSame(' world', $parts->second()->toString());
    }

    public function testSplitAtWithUtf8(): void
    {
        $str = Str::from('Hello 😀 world');
        $parts = $str->splitAt(6);

        $this->assertInstanceOf(Pair::class, $parts);
        $this->assertSame('Hello ', $parts->first()->toString());
        $this->assertSame('😀 world', $parts->second()->toString());
    }

    public function testSplitAtWithOutOfBoundsIndex(): void
    {
        $str = Str::from('Hello');
        $parts = $str->splitAt(10);

        $this->assertSame('Hello', $parts->first()->toString());
        $this->assertSame('', $parts->second()->toString());
    }

    public function testSplitAtWithEmptyString(): void
    {
        $str = Str::new();
        $parts = $str->splitAt(0);

        $this->assertInstanceOf(Pair::class, $parts);
        $this->assertSame('', $parts->first()->toString());
        $this->assertSame('', $parts->second()->toString());
    }

    public function testSplitAtBeginning(): void
    {
        $str = Str::from('Hello');
        $parts = $str->splitAt(0);

        $this->assertSame('', $parts->first()->toString());
        $this->assertSame('Hello', $parts->second()->toString());
    }

    public function testSplitAtEnd(): void
    {
        $str = Str::from('Hello');
        $parts = $str->splitAt(5);

        $this->assertSame('Hello', $parts->first()->toString());
        $this->assertSame('', $parts->second()->toString());
    }

    public function testSplitWhitespace(): void
    {
        $str = Str::from('Hello world	test string');
        $parts = $str->splitWhitespace();

        $this->assertSame(4, $parts->size());

        foreach (['Hello', 'world', 'test', 'string'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitWhitespaceWithConsecutiveSpaces(): void
    {
        $str = Str::from('Hello  world  test');
        $parts = $str->splitWhitespace();

        $this->assertSame(3, $parts->size());

        foreach (['Hello', 'world', 'test'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitWhitespaceWithUtf8Whitespace(): void
    {
        $str = Str::from('Hello  😀  Test');
        $parts = $str->splitWhitespace();

        $this->assertSame(3, $parts->size());

        foreach (['Hello', '😀', 'Test'] as $index => $expected) {
            $part = $parts->get($index)->unwrapOr(null);

            $this->assertSame($expected, $part->toString());
        }
    }

    public function testSplitWhitespaceWithEmptyString(): void
    {
        $str = Str::new();
        $parts = $str->splitWhitespace();

        $this->assertTrue($parts->isEmpty());
    }

    public function testSplitWhitespaceWithOnlyWhitespace(): void
    {
        $str = Str::from("  \t\n  ");
        $parts = $str->splitWhitespace();

        $this->assertTrue($parts->isEmpty());
    }

    public function testSplitWhitespaceWithLeadingAndTrailingSpaces(): void
    {
        $str = Str::from(' hello world ');
        $parts = $str->splitWhitespace();

        $this->assertSame(2, $parts->size());

        $first = $parts->get(0)->unwrapOr(null);
        $second = $parts->get(1)->unwrapOr(null);

        $this->assertSame('hello', $first->toString());
        $this->assertSame('world', $second->toString());
    }
}
