<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrEdgeCaseTest extends TestCase
{
    public function testInsertEdgeCases(): void
    {
        $str = Str::from('Hello');
        $result = $str->insertAt(5, Str::from('World'));
        $this->assertSame('HelloWorld', $result->toString());

        $result = $str->insertAt(2, Str::from(''));
        $this->assertSame('Hello', $result->toString());

        $result = $str->insertAt(1000, Str::from('!'));
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('こんにちは');
        $result = $str->insertAt(2, Str::from('☆'));
        $this->assertSame('こん☆にちは', $result->toString());
    }

    public function testPushEdgeCases(): void
    {
        $str = Str::from('Hello')->append(Str::from(''));
        $this->assertSame('Hello', $str->toString());

        $largeString = \str_repeat('a', 10000);
        $str = Str::from('Hello')->append(Str::from($largeString));
        $this->assertSame('Hello' . $largeString, $str->toString());

        $str = Str::from('Hello')->append(Str::from('🌍🌎🌏'));
        $this->assertSame('Hello🌍🌎🌏', $str->toString());
    }

    public function testRemoveEdgeCases(): void
    {
        $str = Str::from('Hello');
        $modifiedStr = $str->removeAt(4);
        $this->assertSame('Hell', $modifiedStr->toString());

        $str = Str::from('Hello🌍');
        $modifiedStr = $str->removeAt(5);
        $this->assertSame('Hello', $modifiedStr->toString());

        $str = Str::from('Hello');
        $modifiedStr = $str->removeAt(1000);
        $this->assertSame('Hello', $modifiedStr->toString());
    }

    public function testTruncateEdgeCases(): void
    {
        $str = Str::from('Hello');
        $result = $str->truncate(1000000);
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('こんにちは世界');
        $result = $str->truncate(3);
        $this->assertSame('こんに', $result->toString());
    }

    public function testSplitAtEdgeCases(): void
    {
        $str = Str::from('Hello');
        $parts = $str->splitAt(1000);
        $this->assertSame('Hello', $parts->first()->toString());
        $this->assertSame('', $parts->second()->toString());

        $str = Str::from('こんにちは世界');
        $parts = $str->splitAt(4);
        $this->assertSame('こんにち', $parts->first()->toString());
        $this->assertSame('は世界', $parts->second()->toString());
    }

    public function testPadStartEdgeCases(): void
    {
        $str = Str::from('Hello');
        $result = $str->padStart(10, '');
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('Hello');
        $result = $str->padStart(1000, '-');
        $this->assertSame(1000, $result->chars()->size());
        $this->assertStringEndsWith('Hello', $result->toString());

        $str = Str::from('Hello');
        $result = $str->padStart(7, '世');
        $this->assertSame(7, $result->chars()->size());
        $this->assertSame('世世Hello', $result->toString());
    }

    public function testPadEndEdgeCases(): void
    {
        $str = Str::from('Hello');
        $result = $str->padEnd(10, '');
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('Hello');
        $result = $str->padEnd(1000, '-');
        $this->assertSame(1000, $result->size());
        $this->assertStringStartsWith('Hello', $result->toString());

        $str = Str::from('Hello');
        $result = $str->padEnd(7, '世');
        $this->assertSame(7, $result->chars()->size());
        $this->assertSame('Hello世世', $result->toString());
    }

    public function testRepeatEdgeCases(): void
    {
        $str = Str::from('a');
        $result = $str->repeat(10000);
        $this->assertSame(10000, $result->size());

        $str = Str::from('世');
        $result = $str->repeat(5);
        $this->assertSame(5, $result->chars()->size());
        $this->assertSame('世世世世世', $result->toString());

        $str = Str::from('Hello');
        $result = $str->repeat(0);
        $this->assertTrue($result->isEmpty());
    }

    public function testReplaceRangeEdgeCases(): void
    {
        $str = Str::from('Hello');
        $result = $str->replaceRange(10, 5, Str::from('World'));
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('Hello World');
        $result = $str->replaceRange(6, 10000, Str::from('Person'));
        $this->assertSame('Hello Person', $result->toString());

        $str = Str::from('Hello World');
        $result = $str->replaceRange(6, 5, Str::from('Beautiful Person'));
        $this->assertSame('Hello Beautiful Person', $result->toString());

        $str = Str::from('こんにちは世界');
        $result = $str->replaceRange(3, 2, Str::from('ABC'));
        $this->assertSame('こんにABC世界', $result->toString());
    }

    public function testWrapEdgeCases(): void
    {
        $str = Str::from('HelloWorld');
        $result = $str->wrap(1);
        $this->assertSame(
            "H\ne\nl\nl\no\nW\no\nr\nl\nd",
            $result->toString(),
        );

        $str = Str::from('Hello');
        $result = $str->wrap(100);
        $this->assertSame('Hello', $result->toString());

        $str = Str::from('The quick brown fox jumps over the lazy dog');
        $result = $str->wrap(10, "\r\n");
        $this->assertStringContainsString("\r\n", $result->toString());
        $this->assertSame("The quick\r\nbrown fox\r\njumps over\r\nthe lazy\r\ndog", $result->toString());

        $str = Str::from('こんにちは世界こんにちは世界');
        $result = $str->wrap(5);
        $parts = \explode("\n", $result->toString());
        $this->assertSame(
            "こんにちは\n世界こんに\nちは世界",
            $result->toString(),
        );

        foreach ($parts as $part) {
            $this->assertLessThanOrEqual(5, \mb_strlen($part, 'UTF-8'));
        }
    }

    public function testTrimWithZeroWidthChars(): void
    {
        // Zero-width space (U+200B) at start and end
        $str = Str::from("\u{200B}Hello\u{200B}");
        $trimmed = $str->trim();

        $this->assertSame('Hello', $trimmed->toString());
    }

    public function testTrimWithBOM(): void
    {
        // BOM (U+FEFF) at start
        $str = Str::from("\u{FEFF}Hello");
        $trimmed = $str->trim();

        $this->assertSame('Hello', $trimmed->toString());
    }

    public function testTrimWithMixedWhitespaceAndZeroWidth(): void
    {
        // Regular whitespace + zero-width chars
        $str = Str::from(" \u{200B} Hello \u{200B} ");
        $trimmed = $str->trim();

        $this->assertSame('Hello', $trimmed->toString());
    }

    public function testRegexPatternEndingWithU(): void
    {
        // Pattern content ending in 'u' should still work
        $str = Str::from('colour colour');
        $matches = $str->matches('/colou/')->unwrap();

        $this->assertSame(2, $matches->size());

        $first = $matches->get(0)->unwrap();
        $this->assertSame('colou', $first->toString());
    }

    public function testNormalizeEdgeCases(): void
    {
        $composed = Str::from("a\u{030A}");
        $result = $composed->normalize('NFC');
        $this->assertTrue($result->isOk());
        $nfc = $result->unwrap();
        $this->assertSame('å', $nfc->toString());
        $this->assertCount(1, $nfc->chars()->toArray());

        $result = $composed->normalize('NFD');
        $this->assertTrue($result->isOk());
        $nfd = $result->unwrap();
        $this->assertCount(2, $nfd->chars()->toArray());

        $str = Str::from('Café');
        $nfc = $str->normalize('NFC')->unwrap();
        $nfd = $str->normalize('NFD')->unwrap();
        $nfkc = $str->normalize('NFKC')->unwrap();
        $nfkd = $str->normalize('NFKD')->unwrap();

        $this->assertEquals(4, $nfc->chars()->size());
        $this->assertEquals(5, $nfd->chars()->size());
        $this->assertTrue($nfc->isValidUtf8());
        $this->assertTrue($nfd->isValidUtf8());

        $this->assertEquals(4, $nfkc->chars()->size());
        $this->assertEquals(5, $nfkd->chars()->size());
        $this->assertTrue($nfkc->isValidUtf8());
        $this->assertTrue($nfkd->isValidUtf8());

        $nfcHex = \bin2hex($nfc->toString());
        $nfdHex = \bin2hex($nfd->toString());
        $nfkcHex = \bin2hex($nfkc->toString());
        $nfkdHex = \bin2hex($nfkd->toString());

        $this->assertEquals($nfcHex, $nfkcHex);
        $this->assertEquals($nfdHex, $nfkdHex);
        $this->assertNotEquals($nfcHex, $nfdHex);
        $this->assertNotEquals($nfcHex, $nfkdHex);

        $str = Str::from('ℕ'); // U+2115 DOUBLE-STRUCK CAPITAL N
        $nfkc = $str->normalize('NFKC');
        $this->assertTrue($nfkc->isOk());
        $this->assertSame('N', $nfkc->unwrap()->toString());
    }
}
