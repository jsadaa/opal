<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrInspectionTest extends TestCase
{
    public function testCharCountWithAscii(): void
    {
        $str = Str::of('Hello');

        $this->assertSame(5, $str->chars()->size());
    }

    public function testCharCountWithAccents(): void
    {
        $str = Str::of('Héllö');
        $this->assertSame(5, $str->chars()->size(), 'Length should match the number of visible characters');

        $str2 = Str::of('café à la crème');
        $this->assertSame(15, $str2->chars()->size(), 'Length should count each accented character as a single character');
    }

    public function testCharCountWithEmojis(): void
    {
        $str = Str::of('Hello 😀😁😊');
        $this->assertSame(9, $str->chars()->size(), 'Length matches the expected behavior');

        $str2 = Str::of('👨‍👩‍👧‍👦👨‍💻');
        // For complex emojis with ZWJ
        $this->assertEquals(10, $str2->chars()->size());

        $str3 = Str::of('⚠️🚀✅❤️⭐');
        $this->assertEquals(7, $str3->chars()->size());
    }

    public function testIsEmptyWithEmptyString(): void
    {
        $str = Str::of('');

        $this->assertTrue($str->isEmpty());
    }

    public function testIsEmptyWithNonEmptyString(): void
    {
        $str = Str::of('Hello');

        $this->assertFalse($str->isEmpty());
    }

    public function testIsEmptyAfterClear(): void
    {
        $str = Str::of('Hello');
        $emptyStr = $str->clear();

        $this->assertFalse(
            $str->isEmpty(),
            'Original string should remain unchanged',
        );
        $this->assertTrue($emptyStr->isEmpty());
    }

    public function testContainsAsciiSubstring(): void
    {
        $str = Str::of('Hello world');

        $this->assertTrue($str->contains('world'));
        $this->assertTrue($str->contains('Hello'));
        $this->assertTrue($str->contains('o w'));
        $this->assertFalse($str->contains('goodbye'));
    }

    public function testContainsUtf8Substring(): void
    {
        $str = Str::of('Héllö wörld');

        $this->assertTrue($str->contains('ö'));
        $this->assertTrue($str->contains('Héll'));
        $this->assertFalse($str->contains('Hello'));

        $str2 = Str::of('Hello 😀 World 😄');
        $this->assertTrue($str2->contains('😀'));
        $this->assertTrue($str2->contains('😄'));
        $this->assertFalse($str2->contains('😎'));

        $str3 = Str::of('English 中文 العربية Русский');
        $this->assertTrue($str3->contains('中文')); // Chinese
        $this->assertTrue($str3->contains('العربية')); // Arabic
        $this->assertTrue($str3->contains('Русский')); // Russian
    }

    public function testContainsEmptyString(): void
    {
        $str = Str::of('Hello');

        $this->assertTrue($str->contains(''));
    }

    public function testContainsEmptyStringOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertTrue($str->contains(''));
    }

    public function testContainsOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertFalse($str->contains('anything'));
    }

    public function testStartsWith(): void
    {
        $str = Str::of('Hello world');

        $this->assertTrue($str->startsWith('Hello'));
        $this->assertTrue($str->startsWith('H'));
        $this->assertFalse($str->startsWith('hello'));
        $this->assertFalse($str->startsWith('world'));
    }

    public function testStartsWithUtf8(): void
    {
        $str = Str::of('Héllö wörld');

        $this->assertTrue($str->startsWith('Hé'));
        $this->assertFalse($str->startsWith('He'));

        $str2 = Str::of('👍Hello world');
        $this->assertTrue($str2->startsWith('👍'));

        $str3 = Str::of('中文 is Chinese');
        $this->assertTrue($str3->startsWith('中文'));
        $this->assertFalse($str3->startsWith('Chinese'));
    }

    public function testStartsWithEmptyPrefix(): void
    {
        $this->assertTrue(Str::of('Hello')->startsWith(''));
        $this->assertTrue(Str::new()->startsWith(''));
    }

    public function testStartsWithOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertFalse($str->startsWith('Hello'));
    }

    public function testEndsWith(): void
    {
        $str = Str::of('Hello world');

        $this->assertTrue($str->endsWith('world'));
        $this->assertTrue($str->endsWith('d'));
        $this->assertFalse($str->endsWith('World'));
        $this->assertFalse($str->endsWith('Hello'));
    }

    public function testEndsWithUtf8(): void
    {
        $str = Str::of('Héllö wörld');

        $this->assertTrue($str->endsWith('wörld'));
        $this->assertFalse($str->endsWith('world'));

        $str2 = Str::of('Hello world 😀');
        $this->assertTrue($str2->endsWith('😀'));

        $str3 = Str::of('Hello in Arabic is مرحبا');
        $this->assertTrue($str3->endsWith('مرحبا'));
        $this->assertFalse($str3->endsWith('hello'));

        $str4 = Str::of('Multiple scripts: Русский 中文 العربية');
        $this->assertTrue($str4->endsWith('العربية'));
    }

    public function testEndsWithEmptySuffix(): void
    {
        $this->assertTrue(Str::of('Hello')->endsWith(''));
        $this->assertTrue(Str::new()->endsWith(''));
    }

    public function testEndsWithOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertFalse($str->endsWith('Hello'));
    }

    public function testIsValidUtf8WithValidString(): void
    {
        $str = Str::of('Hello 😀 world');
        $this->assertTrue($str->isValidUtf8());

        $mixedStr = Str::of(
            'English, العربية (Arabic), 中文 (Chinese), ' .
            'Русский (Russian), हिन्दी (Hindi), ' .
            '😄😊🍕 (Emoji)',
        );
        $this->assertTrue($mixedStr->isValidUtf8(), 'Devrait accepter tous les caractères UTF-8 valides');
    }

    public function testIsAsciiWithAsciiString(): void
    {
        $str = Str::of('Hello world 123');

        $this->assertTrue($str->isAscii());
    }

    public function testIsAsciiWithNonAsciiString(): void
    {
        $nonAscii = \pack('C*', 72, 195, 169, 108, 108, 111);
        $str = Str::of($nonAscii);

        $this->assertFalse($str->isAscii());
    }

    public function testIsAsciiWithEmojis(): void
    {
        $withEmoji = \pack('C*', 72, 101, 108, 108, 111, 240, 159, 152, 128); // 'Hello😀' in binary
        $str = Str::of($withEmoji);

        $this->assertFalse($str->isAscii());
        $this->assertSame('Hello😀', $str->toString());
    }

    public function testEq(): void
    {
        $str = Str::of('Hello');

        $this->assertTrue($str->eq('Hello'));
        $this->assertTrue($str->eq(Str::of('Hello')));
        $this->assertFalse($str->eq('hello'));
        $this->assertFalse($str->eq(Str::of('World')));
        $this->assertFalse($str->eq(''));
        $this->assertTrue(Str::new()->eq(''));
        $this->assertTrue(Str::new()->eq(Str::new()));
    }

    public function testEqWithUtf8(): void
    {
        $str = Str::of('café');

        $this->assertTrue($str->eq('café'));
        $this->assertFalse($str->eq('cafe'));
        $this->assertTrue($str->eq(Str::of('café')));
    }

    // --- isNumeric ---

    public function testIsNumericWithIntegers(): void
    {
        $this->assertTrue(Str::of('42')->isNumeric());
        $this->assertTrue(Str::of('-3')->isNumeric());
        $this->assertTrue(Str::of('+0')->isNumeric());
        $this->assertTrue(Str::of('0')->isNumeric());
    }

    public function testIsNumericWithFloats(): void
    {
        $this->assertTrue(Str::of('3.14')->isNumeric());
        $this->assertTrue(Str::of('-0.5')->isNumeric());
        $this->assertTrue(Str::of('1e5')->isNumeric());
        $this->assertTrue(Str::of('1.2E-3')->isNumeric());
    }

    public function testIsNumericWithNonNumeric(): void
    {
        $this->assertFalse(Str::of('abc')->isNumeric());
        $this->assertFalse(Str::of('12px')->isNumeric());
        $this->assertFalse(Str::of('')->isNumeric());
        $this->assertFalse(Str::of(' ')->isNumeric());
        $this->assertFalse(Str::of('1.2.3')->isNumeric());
    }

    // --- ASCII inspection (isAscii*) ---

    public function testIsAsciiAlphabetic(): void
    {
        $this->assertTrue(Str::of('Hello')->isAsciiAlphabetic());
        $this->assertTrue(Str::of('abc')->isAsciiAlphabetic());
        $this->assertFalse(Str::of('Hello123')->isAsciiAlphabetic());
        $this->assertFalse(Str::of('Hello World')->isAsciiAlphabetic());
        $this->assertFalse(Str::of('')->isAsciiAlphabetic());
        $this->assertFalse(Str::of('café')->isAsciiAlphabetic());
    }

    public function testIsAsciiAlphanumeric(): void
    {
        $this->assertTrue(Str::of('Hello123')->isAsciiAlphanumeric());
        $this->assertTrue(Str::of('abc')->isAsciiAlphanumeric());
        $this->assertTrue(Str::of('42')->isAsciiAlphanumeric());
        $this->assertFalse(Str::of('Hello World')->isAsciiAlphanumeric());
        $this->assertFalse(Str::of('hello-world')->isAsciiAlphanumeric());
        $this->assertFalse(Str::of('')->isAsciiAlphanumeric());
    }

    public function testIsAsciiDigit(): void
    {
        $this->assertTrue(Str::of('42')->isAsciiDigit());
        $this->assertTrue(Str::of('0')->isAsciiDigit());
        $this->assertFalse(Str::of('-3')->isAsciiDigit());
        $this->assertFalse(Str::of('3.14')->isAsciiDigit());
        $this->assertFalse(Str::of('1e5')->isAsciiDigit());
        $this->assertFalse(Str::of('abc')->isAsciiDigit());
        $this->assertFalse(Str::of('')->isAsciiDigit());
    }

    public function testIsAsciiWhitespace(): void
    {
        $this->assertTrue(Str::of(' ')->isAsciiWhitespace());
        $this->assertTrue(Str::of("\t")->isAsciiWhitespace());
        $this->assertTrue(Str::of(" \t\n")->isAsciiWhitespace());
        $this->assertFalse(Str::of('hello')->isAsciiWhitespace());
        $this->assertFalse(Str::of(' hello ')->isAsciiWhitespace());
        $this->assertFalse(Str::of('')->isAsciiWhitespace());
    }

    // --- Unicode inspection (IntlChar, consistent with Char) ---

    public function testIsAlphabetic(): void
    {
        $this->assertTrue(Str::of('Hello')->isAlphabetic());
        $this->assertTrue(Str::of('café')->isAlphabetic());
        $this->assertTrue(Str::of('Русский')->isAlphabetic());
        $this->assertTrue(Str::of('中文')->isAlphabetic());
        $this->assertFalse(Str::of('Hello123')->isAlphabetic());
        $this->assertFalse(Str::of('Hello World')->isAlphabetic());
        $this->assertFalse(Str::of('')->isAlphabetic());
    }

    public function testIsAlphanumeric(): void
    {
        $this->assertTrue(Str::of('Hello123')->isAlphanumeric());
        $this->assertTrue(Str::of('café42')->isAlphanumeric());
        $this->assertTrue(Str::of('42')->isAlphanumeric());
        $this->assertFalse(Str::of('Hello World')->isAlphanumeric());
        $this->assertFalse(Str::of('hello-world')->isAlphanumeric());
        $this->assertFalse(Str::of('')->isAlphanumeric());
    }

    public function testIsDigit(): void
    {
        $this->assertTrue(Str::of('42')->isDigit());
        $this->assertTrue(Str::of('0')->isDigit());
        $this->assertFalse(Str::of('-3')->isDigit());
        $this->assertFalse(Str::of('3.14')->isDigit());
        $this->assertFalse(Str::of('abc')->isDigit());
        $this->assertFalse(Str::of('')->isDigit());
    }

    public function testIsWhitespace(): void
    {
        $this->assertTrue(Str::of(' ')->isWhitespace());
        $this->assertTrue(Str::of("\t")->isWhitespace());
        $this->assertTrue(Str::of(" \t\n")->isWhitespace());
        $this->assertFalse(Str::of('hello')->isWhitespace());
        $this->assertFalse(Str::of(' hello ')->isWhitespace());
        $this->assertFalse(Str::of('')->isWhitespace());
    }

    public function testIsPunctuation(): void
    {
        $this->assertTrue(Str::of('...')->isPunctuation());
        $this->assertTrue(Str::of('!?')->isPunctuation());
        $this->assertTrue(Str::of(',;:')->isPunctuation());
        $this->assertFalse(Str::of('hello!')->isPunctuation());
        $this->assertFalse(Str::of('')->isPunctuation());
    }

    public function testIsControl(): void
    {
        $this->assertTrue(Str::of("\x00")->isControl());
        $this->assertTrue(Str::of("\x01\x02")->isControl());
        $this->assertFalse(Str::of('hello')->isControl());
        $this->assertFalse(Str::of('')->isControl());
    }

    public function testIsPrintable(): void
    {
        $this->assertTrue(Str::of('Hello World!')->isPrintable());
        $this->assertTrue(Str::of('42')->isPrintable());
        $this->assertFalse(Str::of("Hello\x00")->isPrintable());
        $this->assertFalse(Str::of('')->isPrintable());
    }

    public function testIsHexadecimal(): void
    {
        $this->assertTrue(Str::of('deadbeef')->isHexadecimal());
        $this->assertTrue(Str::of('0123456789abcdefABCDEF')->isHexadecimal());
        $this->assertFalse(Str::of('xyz')->isHexadecimal());
        $this->assertFalse(Str::of('0x1F')->isHexadecimal());
        $this->assertFalse(Str::of('')->isHexadecimal());
    }

    // --- Case inspection (Unicode-aware via mb_*) ---

    public function testIsLowercase(): void
    {
        $this->assertTrue(Str::of('hello')->isLowercase());
        $this->assertTrue(Str::of('hello world')->isLowercase());
        $this->assertTrue(Str::of('42')->isLowercase());
        $this->assertFalse(Str::of('Hello')->isLowercase());
        $this->assertFalse(Str::of('HELLO')->isLowercase());
        $this->assertFalse(Str::of('')->isLowercase());
    }

    public function testIsLowercaseWithUtf8(): void
    {
        $this->assertTrue(Str::of('café')->isLowercase());
        $this->assertTrue(Str::of('résumé')->isLowercase());
        $this->assertFalse(Str::of('Café')->isLowercase());
        $this->assertFalse(Str::of('RÉSUMÉ')->isLowercase());
    }

    public function testIsUppercase(): void
    {
        $this->assertTrue(Str::of('HELLO')->isUppercase());
        $this->assertTrue(Str::of('HELLO WORLD')->isUppercase());
        $this->assertTrue(Str::of('42')->isUppercase());
        $this->assertFalse(Str::of('Hello')->isUppercase());
        $this->assertFalse(Str::of('hello')->isUppercase());
        $this->assertFalse(Str::of('')->isUppercase());
    }

    public function testIsUppercaseWithUtf8(): void
    {
        $this->assertTrue(Str::of('RÉSUMÉ')->isUppercase());
        $this->assertFalse(Str::of('Résumé')->isUppercase());
        $this->assertFalse(Str::of('résumé')->isUppercase());
    }
}
