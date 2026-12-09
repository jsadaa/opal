<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;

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
        $this->assertSame('apple', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('banana', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('cherry', $parts->get(2)->unwrapOr(null)->toString());
    }

    public function testSplitWithUtf8Delimiter(): void
    {
        $str = Str::from('apple😀banana😀cherry');
        $parts = $str->split('😀');

        $this->assertSame(3, $parts->size());
        $this->assertSame('apple', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('banana', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('cherry', $parts->get(2)->unwrapOr(null)->toString());
    }

    public function testSplitWithNonExistentDelimiter(): void
    {
        $str = Str::from('Hello world');
        $parts = $str->split(',');

        $this->assertSame(1, $parts->size());
        $this->assertSame('Hello world', $parts->get(0)->unwrapOr(null)->toString());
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
        $this->assertSame('H', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('e', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('l', $parts->get(2)->unwrapOr(null)->toString());
        $this->assertSame('l', $parts->get(3)->unwrapOr(null)->toString());
        $this->assertSame('o', $parts->get(4)->unwrapOr(null)->toString());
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

    public function testSplitAtWithNegativeIndexClampsToZero(): void
    {
        $str = Str::from('Hello');
        $parts = $str->splitAt(-1);

        $this->assertSame('', $parts->first()->toString());
        $this->assertSame('Hello', $parts->second()->toString());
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
        $this->assertSame('Hello', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('world', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('test', $parts->get(2)->unwrapOr(null)->toString());
        $this->assertSame('string', $parts->get(3)->unwrapOr(null)->toString());
    }

    public function testSplitWhitespaceWithConsecutiveSpaces(): void
    {
        $str = Str::from('Hello  world  test');
        $parts = $str->splitWhitespace();

        $this->assertSame(3, $parts->size());
        $this->assertSame('Hello', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('world', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('test', $parts->get(2)->unwrapOr(null)->toString());
    }

    public function testSplitWhitespaceWithUtf8Whitespace(): void
    {
        $str = Str::from('Hello  😀  Test');
        $parts = $str->splitWhitespace();

        $this->assertSame(3, $parts->size());
        $this->assertSame('Hello', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('😀', $parts->get(1)->unwrapOr(null)->toString());
        $this->assertSame('Test', $parts->get(2)->unwrapOr(null)->toString());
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
        $this->assertSame('hello', $parts->get(0)->unwrapOr(null)->toString());
        $this->assertSame('world', $parts->get(1)->unwrapOr(null)->toString());
    }
}
