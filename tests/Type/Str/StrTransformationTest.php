<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrTransformationTest extends TestCase
{
    public function testToLowercase(): void
    {
        $str = Str::from('Hello WORLD');
        $lower = $str->toLowercase();

        $this->assertSame('Hello WORLD', $str->toString());
        $this->assertSame('hello world', $lower->toString());
    }

    public function testToLowercaseWithEmptyString(): void
    {
        $str = Str::new();
        $lower = $str->toLowercase();

        $this->assertTrue($lower->isEmpty());
    }

    public function testToUppercase(): void
    {
        $str = Str::from('Hello world');
        $upper = $str->toUppercase();

        $this->assertSame('Hello world', $str->toString());
        $this->assertSame('HELLO WORLD', $upper->toString());
    }

    public function testToLowercaseWithVariousUtf8(): void
    {
        $str = Str::from('HÉLLÖ WÖRLD');
        $lower = $str->toLowercase();
        $this->assertSame('héllö wörld', $lower->toString());

        $str2 = Str::from('РУССКИЙ ЯЗЫК'); // RUSSKIY YAZYK
        $lower2 = $str2->toLowercase();
        $this->assertSame('русский язык', $lower2->toString());

        $str3 = Str::from('ΕΛΛΗΝΙΚΆ');
        $lower3 = $str3->toLowercase();
        $this->assertSame('ελληνικά', $lower3->toString());

        $strTurkish = Str::from('İSTANBUL');
        $lowerTurkish = $strTurkish->toLowercase();
        $expectedLower = \mb_strtolower($strTurkish->toString(), 'UTF-8');
        $this->assertSame($expectedLower, $lowerTurkish->toString());
    }

    public function testToUppercaseWithVariousUtf8(): void
    {
        $str = Str::from('héllö wörld');
        $upper = $str->toUppercase();
        $this->assertSame('HÉLLÖ WÖRLD', $upper->toString());

        $str2 = Str::from('русский язык'); // russkiy yazyk
        $upper2 = $str2->toUppercase();
        $this->assertSame('РУССКИЙ ЯЗЫК', $upper2->toString());

        $str3 = Str::from('ελληνικά');
        $upper3 = $str3->toUppercase();
        $this->assertSame('ΕΛΛΗΝΙΚΆ', $upper3->toString());
    }

    public function testNormalizeWithComplexUtf8(): void
    {
        $composed = Str::from('Café'); // U+00E9
        $decomposed = Str::from("Cafe\xCC\x81"); // e + U+0301 COMBINING ACUTE ACCENT

        $normalizedComposed = $composed->normalize('NFC');
        $normalizedDecomposed = $decomposed->normalize('NFC');
        $this->assertSame($normalizedComposed->unwrap()->toString(), $normalizedDecomposed->unwrap()->toString());

        $nfcString = $composed
            ->normalize('NFC')
            ->unwrap()
            ->toString();
        $nfdString = $composed
            ->normalize('NFD')
            ->unwrap()
            ->toString();

        $this->assertTrue($nfcString !== $nfdString);
    }

    public function testTrim(): void
    {
        $str = Str::from('  Hello World  ');
        $trimmed = $str->trim();

        $this->assertSame('  Hello World  ', $str->toString());
        $this->assertSame('Hello World', $trimmed->toString());
    }

    public function testTrimStart(): void
    {
        $str = Str::from('  Hello World  ');
        $trimmed = $str->trimStart();

        $this->assertSame('Hello World  ', $trimmed->toString());
    }

    public function testTrimEnd(): void
    {
        $str = Str::from('  Hello World  ');
        $trimmed = $str->trimEnd();

        $this->assertSame('  Hello World', $trimmed->toString());
    }

    public function testTrimWithUtf8Whitespace(): void
    {
        $str = Str::from(" \u{00A0} \u{2002} Hello World \u{2003} \u{2009} ");
        $trimmed = $str->trim();

        $this->assertEquals('Hello World', $trimmed->toString());
    }

    public function testTrimWithEmptyString(): void
    {
        $str = Str::new();
        $trimmed = $str->trim();

        $this->assertTrue($trimmed->isEmpty());
    }

    public function testNormalize(): void
    {
        $str = Str::from('Hello');

        $normalized = $str->normalize('NFC');

        $this->assertTrue($normalized->unwrap()->isValidUtf8());
    }

    public function testEscapeUnicode(): void
    {
        $str = Str::from('Hello é');
        $escaped = $str->escapeUnicode();

        // escapeUnicode escapes ALL characters to \u{XXXX}
        $this->assertSame(
            '\\u{48}\\u{65}\\u{6c}\\u{6c}\\u{6f}\\u{20}\\u{e9}',
            $escaped->toString(),
        );

        $this->assertGreaterThan($str->byteSize(), $escaped->byteSize());
    }

    public function testEscapeUnicodeWithEmoji(): void
    {
        $str = Str::from('A😀');
        $escaped = $str->escapeUnicode();

        $this->assertSame('\\u{41}\\u{1f600}', $escaped->toString());
    }

    public function testEscapeDebug(): void
    {
        $str = Str::from('Hello é');
        $escaped = $str->escapeDebug();

        // escapeDebug keeps ASCII printable, escapes the rest
        $this->assertSame('Hello \\u{e9}', $escaped->toString());
    }

    public function testEscapeDebugWithControlChars(): void
    {
        $str = Str::from("Hello\tWorld\n");
        $escaped = $str->escapeDebug();

        $this->assertSame('Hello\\u{9}World\\u{a}', $escaped->toString());
    }

    public function testEscapeDebugWithEmoji(): void
    {
        $str = Str::from('Café 😀');
        $escaped = $str->escapeDebug();

        $this->assertSame('Caf\\u{e9} \\u{1f600}', $escaped->toString());
    }

    public function testEscapeEmptyString(): void
    {
        $str = Str::from('');

        $this->assertSame('', $str->escapeUnicode()->toString());
        $this->assertSame('', $str->escapeDebug()->toString());
    }

    public function testEscapeDebugKeepsOnlyPrintableAscii(): void
    {
        $str = Str::from("\x1F ~\x7F");

        $this->assertSame('\\u{1f} ~\\u{7f}', $str->escapeDebug()->toString());
    }

    public function testEscapeUnicodeWithInvalidUtf8(): void
    {
        $invalidByte = Str::from("é\xFFz");
        $truncatedSequence = Str::from("a\xC3z");

        $this->assertSame('\\u{e9}\\u{fffd}\\u{7a}', $invalidByte->escapeUnicode()->toString());
        $this->assertSame('\\u{61}\\u{fffd}\\u{7a}', $truncatedSequence->escapeUnicode()->toString());
    }

    public function testEscapeDebugWithInvalidUtf8(): void
    {
        $invalidByte = Str::from("é\xFFz");
        $truncatedSequence = Str::from("a\xC3z");

        $this->assertSame('\\u{e9}\\u{fffd}z', $invalidByte->escapeDebug()->toString());
        $this->assertSame('a\\u{fffd}z', $truncatedSequence->escapeDebug()->toString());
    }

    public function testNormalizeExtended(): void
    {
        $composed = Str::from('café');
        $decomposed = Str::from("cafe\u{0301}");

        $nfcDecomposed = $decomposed->normalize('NFC')->unwrap();
        $nfcComposed = $composed->normalize('NFC')->unwrap();
        $this->assertSame($nfcComposed->toString(), $nfcDecomposed->toString());

        $nfdDecomposed = $decomposed->normalize('NFD')->unwrap();
        $nfdComposed = $composed->normalize('NFD')->unwrap();
        $this->assertSame($nfdDecomposed->toString(), $nfdComposed->toString());

        $ligature = Str::from('ﬁ'); // U+FB01 LATIN SMALL LIGATURE FI
        $separate = Str::from('fi');

        $nfkcLigature = $ligature->normalize('NFKC')->unwrap();
        $this->assertSame($separate->toString(), $nfkcLigature->toString());

        $fraction = Str::from('½'); // U+00BD VULGAR FRACTION ONE HALF
        $nfkcFraction = $fraction->normalize('NFKC')->unwrap();
        $this->assertNotSame($fraction->toString(), $nfkcFraction->toString());

        $math = Str::from('ℕ'); // U+2115 DOUBLE-STRUCK CAPITAL N
        $nfkcMath = $math->normalize('NFKC')->unwrap();
        $this->assertSame('N', $nfkcMath->toString());

        $hangulComposed = Str::from('한'); // U+D55C HANGUL SYLLABLE HAN
        $hangulNfd = $hangulComposed->normalize('NFD')->unwrap();
        $hangulNfc = $hangulNfd->normalize('NFC')->unwrap();
        $this->assertSame($hangulComposed->toString(), $hangulNfc->toString());

        $emoji = Str::from('👨‍👩‍👧');
        $emojiNfc = $emoji->normalize('NFC')->unwrap();
        $this->assertTrue($emojiNfc->isValidUtf8());

        $empty = Str::new();
        $emptyNfc = $empty->normalize('NFC')->unwrap();
        $this->assertTrue($emptyNfc->isEmpty());

        $ascii = Str::from('Hello, world!');
        $asciiNfc = $ascii->normalize('NFC')->unwrap();
        $this->assertSame($ascii->toString(), $asciiNfc->toString());

        $mixed = Str::from('Café ñ Київ 东京 مرحبا');
        $mixedNfc = $mixed->normalize('NFC')->unwrap();
        $this->assertTrue($mixedNfc->isValidUtf8());
    }

    public function testNormalizeEmptyString(): void
    {
        $emptyStr = Str::new();
        $normalized = $emptyStr->normalize('NFC');
        $this->assertTrue($normalized->isOk());
        $this->assertTrue($normalized->unwrap()->isEmpty());
    }

    public function testNormalizeComparison(): void
    {
        $str = Str::from('café résumé');

        $nfc = $str->normalize('NFC')->unwrap();
        $nfd = $str->normalize('NFD')->unwrap();
        $nfkc = $str->normalize('NFKC')->unwrap();
        $nfkd = $str->normalize('NFKD')->unwrap();

        $this->assertTrue($nfc->isValidUtf8());
        $this->assertTrue($nfd->isValidUtf8());
        $this->assertTrue($nfkc->isValidUtf8());
        $this->assertTrue($nfkd->isValidUtf8());

        $nfcAgain = $nfc->normalize('NFC')->unwrap();
        $this->assertEquals($nfc->toString(), $nfcAgain->toString());

        $nfcLen = $nfc->chars()->size();
        $nfdLen = $nfd->chars()->size();

        // NFD splits each of the three é into e and a combining accent.
        $this->assertEquals(11, $nfcLen);
        $this->assertEquals(14, $nfdLen);

        $composedE = Str::from('é');
        $decomposedE = Str::from("e\u{0301}");

        $composedNFC = $composedE->normalize('NFC')->unwrap();
        $decomposedNFC = $decomposedE->normalize('NFC')->unwrap();
        $this->assertSame($composedNFC->toString(), $decomposedNFC->toString());
    }

    public function testNormalizeForComparisons(): void
    {
        $str1 = Str::from('café');
        $str2 = Str::from("cafe\u{0301}");

        $this->assertNotEquals($str1->bytes()->toArray(), $str2->bytes()->toArray());

        $nfc1 = $str1->normalize('NFC')->unwrap();
        $nfc2 = $str2->normalize('NFC')->unwrap();
        $this->assertEquals($nfc1->bytes()->toArray(), $nfc2->bytes()->toArray());

        $nfd1 = $str1->normalize('NFD')->unwrap();
        $nfd2 = $str2->normalize('NFD')->unwrap();
        $this->assertEquals($nfd1->bytes()->toArray(), $nfd2->bytes()->toArray());
    }

    public function testPadStart(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padStart(10, '-');

        $this->assertSame('Hello', $str->toString());
        $this->assertSame('-----Hello', $padded->toString());
    }

    public function testPadStartWithSmallerTarget(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padStart(3, '-');

        $this->assertSame('Hello', $padded->toString());
    }

    public function testPadStartWithMultiCharPad(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padStart(10, 'ab');

        $this->assertSame('ababaHello', $padded->toString());
    }

    public function testPadStartWithUtf8(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padStart(10, '😀');

        $this->assertStringStartsWith('😀', $padded->toString());
        $this->assertStringEndsWith('Hello', $padded->toString());
        $this->assertGreaterThan($str->chars()->size(), $padded->chars()->size());
        $this->assertSame(10, $padded->chars()->size());
    }

    public function testPadEnd(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padEnd(10, '-');

        $this->assertSame('Hello', $str->toString());
        $this->assertSame('Hello-----', $padded->toString());
    }

    public function testPadEndWithSmallerTarget(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padEnd(3, '-');

        $this->assertSame('Hello', $padded->toString());
    }

    public function testPadEndWithMultiCharPad(): void
    {
        $str = Str::from('Hello');
        $padded = $str->padEnd(10, 'ab');

        $this->assertSame('Helloababa', $padded->toString());
    }

    public function testRepeat(): void
    {
        $str = Str::from('abc');
        $repeated = $str->repeat(3);

        $this->assertSame('abc', $str->toString());
        $this->assertSame('abcabcabc', $repeated->toString());
    }

    public function testRepeatWithZeroCount(): void
    {
        $str = Str::from('abc');
        $repeated = $str->repeat(0);

        $this->assertTrue($repeated->isEmpty());
    }

    public function testWrap(): void
    {
        $str = Str::from('The quick brown fox jumps over the lazy dog');
        $wrapped = $str->wrap(10);

        $lines = \preg_split('/\r?\n/', $wrapped->toString());
        $this->assertCount(5, $lines);
        $this->assertSame('The quick', $lines[0]);
        $this->assertStringContainsString('brown fox', $lines[1]);
        $this->assertStringContainsString('jumps over', $lines[2]);
        $this->assertStringContainsString('the lazy', $lines[3]);
        $this->assertStringContainsString('dog', $lines[4]);
    }

    public function testWrapWithCustomBreak(): void
    {
        $str = Str::from('The quick brown fox jumps over the lazy dog');
        $wrapped = $str->wrap(10, '<br>');

        $this->assertSame('The quick<br>brown fox<br>jumps over<br>the lazy<br>dog', $wrapped->toString());

        $wrappedWithStrBreak = Str::from('The quick brown')->wrap(10, Str::from('|'));
        $this->assertSame('The quick|brown', $wrappedWithStrBreak->toString());
    }

    public function testWrapCutsWordsLongerThanTheWidth(): void
    {
        foreach ([
            ['Supercalifragilistic is long', 5, 'Super|calif|ragil|istic|is|long'],
            ['a Supercalifragilistic b', 5, 'a|Super|calif|ragil|istic|b'],
            ['abcdefghi jk', 4, 'abcd|efgh|i jk'],
        ] as [$value, $width, $expected]) {
            $wrapped = Str::from($value)
                ->wrap($width, '|')
                ->toString();

            $this->assertSame($expected, $wrapped);
        }
    }

    public function testWrapCollapsesWhitespace(): void
    {
        $wrapped = Str::from("  one   two\n\nthree\tfour  ")
            ->wrap(9, '|')
            ->toString();

        $this->assertSame('one two|three|four', $wrapped);
    }

    public function testWrapCollapsesWhitespaceWhenTheStringFits(): void
    {
        foreach ([['a  b', 'a b'], ['  hi  ', 'hi'], ["one\ntwo", 'one two']] as [$value, $expected]) {
            $wrapped = Str::from($value)
                ->wrap(80, '|')
                ->toString();

            $this->assertSame($expected, $wrapped);
        }
    }

    public function testWrapCountsCharactersNotBytes(): void
    {
        $wrapped = Str::from('été à côté déjà')
            ->wrap(6, '|')
            ->toString();

        $this->assertSame('été à|côté|déjà', $wrapped);
    }

    public function testWrapBreaksBetweenWordsAtSmallWidths(): void
    {
        foreach ([['été', 2, 'ét|é'], ['a b', 2, 'a|b'], ["ab  cd\nef", 3, 'ab|cd|ef']] as [$value, $width, $expected]) {
            $wrapped = Str::from($value)
                ->wrap($width, '|')
                ->toString();

            $this->assertSame($expected, $wrapped);
        }
    }

    public function testStripPrefixWithMatch(): void
    {
        $str = Str::from('HelloWorld');
        $stripped = $str->stripPrefix('Hello');

        $this->assertSame('HelloWorld', $str->toString());
        $this->assertSame('World', $stripped->toString());
    }

    public function testStripPrefixWithoutMatch(): void
    {
        $str = Str::from('HelloWorld');
        $stripped = $str->stripPrefix('Hi');

        $this->assertSame('HelloWorld', $stripped->toString());
    }

    public function testStripPrefixWithUtf8(): void
    {
        $str = Str::from('😀étudiant');
        $stripped = $str->stripPrefix('😀');

        $this->assertSame('étudiant', $stripped->toString());
    }

    public function testStripSuffixWithMatch(): void
    {
        $str = Str::from('HelloWorld');
        $stripped = $str->stripSuffix('World');

        $this->assertSame('HelloWorld', $str->toString());
        $this->assertSame('Hello', $stripped->toString());
    }

    public function testStripSuffixWithoutMatch(): void
    {
        $str = Str::from('HelloWorld');
        $stripped = $str->stripSuffix('Universe');

        $this->assertSame('HelloWorld', $stripped->toString());
    }

    public function testStripSuffixWithUtf8(): void
    {
        $str = Str::from('maison😀');
        $stripped = $str->stripSuffix('😀');

        $this->assertSame('maison', $stripped->toString());
    }
}
