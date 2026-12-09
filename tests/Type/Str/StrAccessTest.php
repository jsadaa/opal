<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

use Opal\Type\Char;
use Opal\Type\Str;
use Opal\Type\Str\Exception\RegexError;
use PHPUnit\Framework\TestCase;

final class StrAccessTest extends TestCase
{
    public function testGetValidIndices(): void
    {
        $str = Str::from('Hello');
        $substr = $str->getRange(0, 2);

        $this->assertTrue($substr->isSome());
        $value = $substr->unwrapOr(null);
        $this->assertInstanceOf(Str::class, $value);
        $this->assertSame('He', $value->toString());
    }

    public function testGetUtf8String(): void
    {
        $str = Str::from('Héllö');
        $substr = $str->getRange(0, 3);

        $this->assertTrue($substr->isSome());
        $value = $substr->unwrapOr(null);
        $this->assertSame('Hél', $value->toString());
    }

    public function testGetComplexUtf8(): void
    {
        $str = Str::from('Hello 🌍 你好 مرحبا');
        $substr = $str->getRange(6, 1);

        $this->assertTrue($substr->isSome());
        $value = $substr->unwrapOr(null);
        $this->assertSame('🌍', $value->toString());

        $substr2 = $str->getRange(8, 2);
        $this->assertTrue($substr2->isSome());
        $value2 = $substr2->unwrapOr(null);
        $this->assertSame('你好', $value2->toString());
    }

    public function testGetOutOfBoundsIndices(): void
    {
        $str = Str::from('Hello');

        $substr1 = $str->getRange(10, 2);
        $this->assertTrue(
            $substr1->isNone(),
        );

        $substr2 = $str->getRange(3, 10);
        $this->assertTrue($substr2->isSome());
        $this->assertEquals(Str::from('lo'), $substr2->unwrapOr(Str::from('')));
    }

    public function testGetEdgeCase(): void
    {
        $str = Str::from('Hello');
        $substr = $str->getRange(2, 3);

        $this->assertTrue($substr->isSome());
        $value = $substr->unwrapOr(null);
        $this->assertSame('llo', $value->toString());
    }

    public function testGetOnEmptyString(): void
    {
        $str = Str::new();
        $substr = $str->getRange(0, 1);

        $this->assertTrue($substr->isNone());
    }

    public function testFindAsciiSubstring(): void
    {
        $str = Str::from('Hello world');
        $position = $str->find('world');

        $this->assertTrue($position->isSome());
        $this->assertSame(6, $position->unwrapOr(-1));
    }

    public function testFindUtf8Substring(): void
    {
        $str = Str::from('Héllö wörld');

        $position = $str->find('ö');

        $this->assertTrue($position->isSome());
        $this->assertEquals(4, $position->unwrapOr(-1));
    }

    public function testFindNonExistentSubstring(): void
    {
        $str = Str::from('Hello world');
        $position = $str->find('goodbye');

        $this->assertTrue($position->isNone());
    }

    public function testFindEmptySubstring(): void
    {
        $str = Str::from('Hello');
        $position = $str->find('');

        $this->assertTrue($position->isSome());
        $this->assertSame(0, $position->unwrapOr(-1));
    }

    public function testFindOnEmptyString(): void
    {
        $str = Str::new();
        $position = $str->find('a');

        $this->assertTrue($position->isNone());
    }

    public function testChars(): void
    {
        $str = Str::from('Hello');
        $chars = $str->chars();

        $this->assertSame(5, $chars->size());
        $this->assertSame(['H', 'e', 'l', 'l', 'o'], $chars->map(static fn(Char $char) => $char->toString())->toArray());
    }

    public function testCharsWithUtf8(): void
    {
        $str = Str::from('Héllö');
        $chars = $str->chars();

        $this->assertSame(5, $chars->size());
        $this->assertEquals(['H', 'é', 'l', 'l', 'ö'], $chars->map(static fn(Char $char) => $char->toString())->toArray());
    }

    public function testCharsWithEmoji(): void
    {
        $str = Str::from('Hello😀');
        $chars = $str->chars();

        $this->assertSame(6, $chars->size());
        $this->assertEquals(['H', 'e', 'l', 'l', 'o', '😀'], $chars->map(static fn(Char $char) => $char->toString())->toArray());
    }

    public function testCharsOnEmptyString(): void
    {
        $str = Str::new();
        $chars = $str->chars();

        $this->assertTrue($chars->isEmpty());
    }

    public function testBytes(): void
    {
        $str = Str::from('AB');
        $bytes = $str->bytes();

        $this->assertSame(2, $bytes->size());
        $this->assertSame([65, 66], $bytes->toArray());
    }

    public function testBytesWithUtf8(): void
    {
        $str = Str::from('é');
        $bytes = $str->bytes();

        // UTF-8 representation of é is 2 bytes (195, 169)
        $this->assertSame(2, $bytes->size());
        $this->assertSame([195, 169], $bytes->toArray());
    }

    public function testBytesOnEmptyString(): void
    {
        $str = Str::new();
        $bytes = $str->bytes();

        $this->assertTrue($bytes->isEmpty());
    }

    public function testLines(): void
    {
        $str = Str::from("Line 1\nLine 2\nLine 3");
        $lines = $str->lines();

        $this->assertSame(3, $lines->size());
        $this->assertSame(
            ['Line 1', 'Line 2', 'Line 3'],
            $lines->map(static fn(Str $line) => $line->toString())->toArray(),
        );
    }

    public function testLinesWithEmptyString(): void
    {
        $str = Str::new();
        $lines = $str->lines();

        $this->assertSame(0, $lines->size());
    }

    public function testMatches(): void
    {
        $str = Str::from('apple banana cherry apple');
        $matches = $str->matches("/a\w+/u")->unwrap();

        $this->assertEquals(3, $matches->size());
        $this->assertSame(['apple', 'anana', 'apple'], $matches->map(static fn(Str $match) => $match->toString())->toArray());
    }

    public function testMatchesWithBracketDelimitersKeepsModifiers(): void
    {
        $str = Str::from('ABC');

        foreach (['{b}i', '(b)i', '[b]i', '<b>i'] as $pattern) {
            $matches = $str->matches($pattern)->unwrap();

            $this->assertSame(['B'], $matches->map(static fn(Str $match) => $match->toString())->toArray(), $pattern);
        }
    }

    public function testMatchesNoMatches(): void
    {
        $str = Str::from('apple banana cherry');
        $matches = $str->matches("/z\w+/u")->unwrap();

        $this->assertTrue($matches->isEmpty());
    }

    public function testMatchesWithInvalidPatternReturnsRegexError(): void
    {
        foreach (['apple', ''] as $subject) {
            $result = Str::from($subject)->matches('/invalid[/');

            $this->assertInstanceOf(RegexError::class, $result->unwrapErr(), "subject '$subject'");
            $this->assertStringStartsWith('Compilation failed: missing terminating ]', $result->unwrapErr()->getMessage());
        }
    }

    public function testMatchesWithRealUtf8(): void
    {
        $str = Str::from('été automne hiver été');
        $matches = $str->matches("/é\w+/u")->unwrap();

        $this->assertSame(2, $matches->size());
        $this->assertSame(['été', 'été'], $matches->map(static fn(Str $match) => $match->toString())->toArray());

        $str2 = Str::from('😄 hello 😁 world 😀');
        $matches2 = $str2
            ->matches('/😄|😁|😀/u')
            ->unwrap()
            ->map(static fn(Str $match) => $match->toString());

        $this->assertSame(3, $matches2->size());
        $this->assertContains('😄', $matches2->toArray());
        $this->assertContains('😁', $matches2->toArray());
        $this->assertContains('😀', $matches2->toArray());

        $str3 = Str::from('Hello مرحبا world');
        $matches3 = $str3
            ->matches("/م\w+/u")
            ->unwrap()
            ->map(static fn(Str $match) => $match->toString());

        $this->assertSame(1, $matches3->size());
        $this->assertContains('مرحبا', $matches3->toArray());
    }

    public function testMatchIndices(): void
    {
        $str = Str::from('apple orange banana apple');
        $indices = $str->matchIndices("/a\w+e/")->unwrap();

        $this->assertGreaterThan(0, $indices->size());

        $firstMatch = $indices->get(0)->unwrap();

        $this->assertSame('apple', $firstMatch->second()->toString());
    }

    public function testMatchIndicesWithInvalidPatternReturnsRegexError(): void
    {
        foreach (['apple', ''] as $subject) {
            $result = Str::from($subject)->matchIndices('/invalid[/');

            $this->assertInstanceOf(RegexError::class, $result->unwrapErr(), "subject '$subject'");
            $this->assertStringStartsWith('Compilation failed: missing terminating ]', $result->unwrapErr()->getMessage());
        }
    }

    public function testEmptyPatternReturnsRegexError(): void
    {
        $str = Str::from('apple');

        foreach ([$str->matches(''), $str->matchIndices(''), $str->removeMatches(''), $str->replaceRegex('', 'X')] as $result) {
            $this->assertSame('Empty regular expression', $result->unwrapErr()->getMessage());
        }
    }

    public function testMatchIndicesWithComplexUtf8(): void
    {
        $str = Str::from('Hello 😄 world 😁 test 😀');
        $indices = $str->matchIndices('/😄|😁|😀/u')->unwrap();

        $this->assertSame(3, $indices->size());

        $firstMatch = $indices->get(0)->unwrap();
        $secondMatch = $indices->get(1)->unwrap();
        $thirdMatch = $indices->get(2)->unwrap();

        $this->assertSame('😄', $firstMatch->second()->toString());
        $this->assertSame('😁', $secondMatch->second()->toString());
        $this->assertSame('😀', $thirdMatch->second()->toString());
        $this->assertGreaterThan($secondMatch->first(), $thirdMatch->first());

        $str2 = Str::from('en English, zh 中文, ar العربية, ru Русский');
        $indices2 = $str2->matchIndices("/[\p{Han}\p{Arabic}\p{Cyrillic}]+/u")->unwrap();

        $this->assertSame(3, $indices2->size());

        foreach (['中文', 'العربية', 'Русский'] as $index => $expected) {
            $match = $indices2->get($index)->unwrap();

            $this->assertSame($expected, $match->second()->toString());
        }
    }
}
