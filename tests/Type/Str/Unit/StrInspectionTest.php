<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class StrInspectionTest extends TestCase
{
    public function testCharCountWithAscii(): void
    {
        $str = Str::from('Hello');

        $this->assertSame(5, $str->chars()->size());
    }

    public function testCharCountWithAccents(): void
    {
        $str = Str::from('Héllö');
        $this->assertSame(5, $str->chars()->size(), 'Length should match the number of visible characters');

        $str2 = Str::from('café à la crème');
        $this->assertSame(15, $str2->chars()->size(), 'Length should count each accented character as a single character');
    }

    public function testCharCountWithEmojis(): void
    {
        $str = Str::from('Hello 😀😁😊');
        $this->assertSame(9, $str->chars()->size(), 'Length matches the expected behavior');

        $str2 = Str::from('👨‍👩‍👧‍👦👨‍💻');
        // For complex emojis with ZWJ
        $this->assertEquals(10, $str2->chars()->size());

        $str3 = Str::from('⚠️🚀✅❤️⭐');
        $this->assertEquals(7, $str3->chars()->size());
    }

    public function testIsEmptyWithEmptyString(): void
    {
        $str = Str::from('');

        $this->assertTrue($str->isEmpty());
    }

    public function testIsEmptyWithNonEmptyString(): void
    {
        $str = Str::from('Hello');

        $this->assertFalse($str->isEmpty());
    }

    public function testIsEmptyAfterClear(): void
    {
        $str = Str::from('Hello');
        $emptyStr = $str->clear();

        $this->assertFalse(
            $str->isEmpty(),
            'Original string should remain unchanged',
        );
        $this->assertTrue($emptyStr->isEmpty());
    }

    public function testContainsAsciiSubstring(): void
    {
        $str = Str::from('Hello world');

        $this->assertTrue($str->contains('world'));
        $this->assertTrue($str->contains('Hello'));
        $this->assertTrue($str->contains('o w'));
        $this->assertFalse($str->contains('goodbye'));
    }

    public function testContainsUtf8Substring(): void
    {
        $str = Str::from('Héllö wörld');

        $this->assertTrue($str->contains('ö'));
        $this->assertTrue($str->contains('Héll'));
        $this->assertFalse($str->contains('Hello'));

        $str2 = Str::from('Hello 😀 World 😄');
        $this->assertTrue($str2->contains('😀'));
        $this->assertTrue($str2->contains('😄'));
        $this->assertFalse($str2->contains('😎'));

        $str3 = Str::from('English 中文 العربية Русский');
        $this->assertTrue($str3->contains('中文')); // Chinese
        $this->assertTrue($str3->contains('العربية')); // Arabic
        $this->assertTrue($str3->contains('Русский')); // Russian
    }

    public function testContainsEmptyString(): void
    {
        $str = Str::from('Hello');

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
        $str = Str::from('Hello world');

        $this->assertTrue($str->startsWith('Hello'));
        $this->assertTrue($str->startsWith('H'));
        $this->assertFalse($str->startsWith('hello'));
        $this->assertFalse($str->startsWith('world'));
    }

    public function testStartsWithUtf8(): void
    {
        $str = Str::from('Héllö wörld');

        $this->assertTrue($str->startsWith('Hé'));
        $this->assertFalse($str->startsWith('He'));

        $str2 = Str::from('👍Hello world');
        $this->assertTrue($str2->startsWith('👍'));

        $str3 = Str::from('中文 is Chinese');
        $this->assertTrue($str3->startsWith('中文'));
        $this->assertFalse($str3->startsWith('Chinese'));
    }

    public function testStartsWithEmptyPrefix(): void
    {
        $this->assertTrue(Str::from('Hello')->startsWith(''));
        $this->assertTrue(Str::new()->startsWith(''));
    }

    public function testStartsWithOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertFalse($str->startsWith('Hello'));
    }

    public function testEndsWith(): void
    {
        $str = Str::from('Hello world');

        $this->assertTrue($str->endsWith('world'));
        $this->assertTrue($str->endsWith('d'));
        $this->assertFalse($str->endsWith('World'));
        $this->assertFalse($str->endsWith('Hello'));
    }

    public function testEndsWithUtf8(): void
    {
        $str = Str::from('Héllö wörld');

        $this->assertTrue($str->endsWith('wörld'));
        $this->assertFalse($str->endsWith('world'));

        $str2 = Str::from('Hello world 😀');
        $this->assertTrue($str2->endsWith('😀'));

        $str3 = Str::from('Hello in Arabic is مرحبا');
        $this->assertTrue($str3->endsWith('مرحبا'));
        $this->assertFalse($str3->endsWith('hello'));

        $str4 = Str::from('Multiple scripts: Русский 中文 العربية');
        $this->assertTrue($str4->endsWith('العربية'));
    }

    public function testEndsWithEmptySuffix(): void
    {
        $this->assertTrue(Str::from('Hello')->endsWith(''));
        $this->assertTrue(Str::new()->endsWith(''));
    }

    public function testEndsWithOnEmptyStr(): void
    {
        $str = Str::new();

        $this->assertFalse($str->endsWith('Hello'));
    }

    public function testIsValidUtf8WithValidString(): void
    {
        $str = Str::from('Hello 😀 world');
        $this->assertTrue($str->isValidUtf8());

        $mixedStr = Str::from(
            'English, العربية (Arabic), 中文 (Chinese), ' .
            'Русский (Russian), हिन्दी (Hindi), ' .
            '😄😊🍕 (Emoji)',
        );
        $this->assertTrue($mixedStr->isValidUtf8(), 'Devrait accepter tous les caractères UTF-8 valides');
    }

    public function testIsAsciiWithAsciiString(): void
    {
        $str = Str::from('Hello world 123');

        $this->assertTrue($str->isAscii());
    }

    public function testIsAsciiWithNonAsciiString(): void
    {
        $nonAscii = \pack('C*', 72, 195, 169, 108, 108, 111);
        $str = Str::from($nonAscii);

        $this->assertFalse($str->isAscii());
    }

    public function testIsAsciiWithEmojis(): void
    {
        $withEmoji = \pack('C*', 72, 101, 108, 108, 111, 240, 159, 152, 128); // 'Hello😀' in binary
        $str = Str::from($withEmoji);

        $this->assertFalse($str->isAscii());
        $this->assertSame('Hello😀', $str->toString());
    }

    public function testEq(): void
    {
        $str = Str::from('Hello');

        $this->assertTrue($str->eq('Hello'));
        $this->assertTrue($str->eq(Str::from('Hello')));
        $this->assertFalse($str->eq('hello'));
        $this->assertFalse($str->eq(Str::from('World')));
        $this->assertFalse($str->eq(''));
        $this->assertTrue(Str::new()->eq(''));
        $this->assertTrue(Str::new()->eq(Str::new()));
    }

    public function testEqWithUtf8(): void
    {
        $str = Str::from('café');

        $this->assertTrue($str->eq('café'));
        $this->assertFalse($str->eq('cafe'));
        $this->assertTrue($str->eq(Str::from('café')));
    }

    // --- isNumeric ---

    public function testIsNumericWithIntegers(): void
    {
        $this->assertTrue(Str::from('42')->isNumeric());
        $this->assertTrue(Str::from('-3')->isNumeric());
        $this->assertTrue(Str::from('+0')->isNumeric());
        $this->assertTrue(Str::from('0')->isNumeric());
    }

    public function testIsNumericWithFloats(): void
    {
        $this->assertTrue(Str::from('3.14')->isNumeric());
        $this->assertTrue(Str::from('-0.5')->isNumeric());
        $this->assertTrue(Str::from('1e5')->isNumeric());
        $this->assertTrue(Str::from('1.2E-3')->isNumeric());
    }

    public function testIsNumericWithNonNumeric(): void
    {
        $this->assertFalse(Str::from('abc')->isNumeric());
        $this->assertFalse(Str::from('12px')->isNumeric());
        $this->assertFalse(Str::from('')->isNumeric());
        $this->assertFalse(Str::from(' ')->isNumeric());
        $this->assertFalse(Str::from('1.2.3')->isNumeric());
    }

    // --- ASCII inspection (isAscii*) ---

    public function testIsAsciiAlphabetic(): void
    {
        $this->assertTrue(Str::from('Hello')->isAsciiAlphabetic());
        $this->assertTrue(Str::from('abc')->isAsciiAlphabetic());
        $this->assertFalse(Str::from('Hello123')->isAsciiAlphabetic());
        $this->assertFalse(Str::from('Hello World')->isAsciiAlphabetic());
        $this->assertFalse(Str::from('')->isAsciiAlphabetic());
        $this->assertFalse(Str::from('café')->isAsciiAlphabetic());
    }

    public function testIsAsciiAlphanumeric(): void
    {
        $this->assertTrue(Str::from('Hello123')->isAsciiAlphanumeric());
        $this->assertTrue(Str::from('abc')->isAsciiAlphanumeric());
        $this->assertTrue(Str::from('42')->isAsciiAlphanumeric());
        $this->assertFalse(Str::from('Hello World')->isAsciiAlphanumeric());
        $this->assertFalse(Str::from('hello-world')->isAsciiAlphanumeric());
        $this->assertFalse(Str::from('')->isAsciiAlphanumeric());
    }

    public function testIsAsciiDigit(): void
    {
        $this->assertTrue(Str::from('42')->isAsciiDigit());
        $this->assertTrue(Str::from('0')->isAsciiDigit());
        $this->assertFalse(Str::from('-3')->isAsciiDigit());
        $this->assertFalse(Str::from('3.14')->isAsciiDigit());
        $this->assertFalse(Str::from('1e5')->isAsciiDigit());
        $this->assertFalse(Str::from('abc')->isAsciiDigit());
        $this->assertFalse(Str::from('')->isAsciiDigit());
    }

    public function testIsAsciiWhitespace(): void
    {
        $this->assertTrue(Str::from(' ')->isAsciiWhitespace());
        $this->assertTrue(Str::from("\t")->isAsciiWhitespace());
        $this->assertTrue(Str::from(" \t\n")->isAsciiWhitespace());
        $this->assertFalse(Str::from('hello')->isAsciiWhitespace());
        $this->assertFalse(Str::from(' hello ')->isAsciiWhitespace());
        $this->assertFalse(Str::from('')->isAsciiWhitespace());
    }

    // --- Unicode inspection (IntlChar, consistent with Char) ---

    public function testIsAlphabetic(): void
    {
        $this->assertTrue(Str::from('Hello')->isAlphabetic());
        $this->assertTrue(Str::from('café')->isAlphabetic());
        $this->assertTrue(Str::from('Русский')->isAlphabetic());
        $this->assertTrue(Str::from('中文')->isAlphabetic());
        $this->assertFalse(Str::from('Hello123')->isAlphabetic());
        $this->assertFalse(Str::from('Hello World')->isAlphabetic());
        $this->assertFalse(Str::from('')->isAlphabetic());
    }

    public function testIsAlphanumeric(): void
    {
        $this->assertTrue(Str::from('Hello123')->isAlphanumeric());
        $this->assertTrue(Str::from('café42')->isAlphanumeric());
        $this->assertTrue(Str::from('42')->isAlphanumeric());
        $this->assertFalse(Str::from('Hello World')->isAlphanumeric());
        $this->assertFalse(Str::from('hello-world')->isAlphanumeric());
        $this->assertFalse(Str::from('')->isAlphanumeric());
    }

    public function testIsDigit(): void
    {
        $this->assertTrue(Str::from('42')->isDigit());
        $this->assertTrue(Str::from('0')->isDigit());
        $this->assertFalse(Str::from('-3')->isDigit());
        $this->assertFalse(Str::from('3.14')->isDigit());
        $this->assertFalse(Str::from('abc')->isDigit());
        $this->assertFalse(Str::from('')->isDigit());
    }

    public function testIsWhitespace(): void
    {
        $this->assertTrue(Str::from(' ')->isWhitespace());
        $this->assertTrue(Str::from("\t")->isWhitespace());
        $this->assertTrue(Str::from(" \t\n")->isWhitespace());
        $this->assertFalse(Str::from('hello')->isWhitespace());
        $this->assertFalse(Str::from(' hello ')->isWhitespace());
        $this->assertFalse(Str::from('')->isWhitespace());
    }

    public function testIsPunctuation(): void
    {
        $this->assertTrue(Str::from('...')->isPunctuation());
        $this->assertTrue(Str::from('!?')->isPunctuation());
        $this->assertTrue(Str::from(',;:')->isPunctuation());
        $this->assertFalse(Str::from('hello!')->isPunctuation());
        $this->assertFalse(Str::from('')->isPunctuation());
    }

    public function testIsControl(): void
    {
        $this->assertTrue(Str::from("\x00")->isControl());
        $this->assertTrue(Str::from("\x01\x02")->isControl());
        $this->assertFalse(Str::from('hello')->isControl());
        $this->assertFalse(Str::from('')->isControl());
    }

    public function testIsPrintable(): void
    {
        $this->assertTrue(Str::from('Hello World!')->isPrintable());
        $this->assertTrue(Str::from('42')->isPrintable());
        $this->assertFalse(Str::from("Hello\x00")->isPrintable());
        $this->assertFalse(Str::from('')->isPrintable());
    }

    public function testIsHexadecimal(): void
    {
        $this->assertTrue(Str::from('deadbeef')->isHexadecimal());
        $this->assertTrue(Str::from('0123456789abcdefABCDEF')->isHexadecimal());
        $this->assertFalse(Str::from('xyz')->isHexadecimal());
        $this->assertFalse(Str::from('0x1F')->isHexadecimal());
        $this->assertFalse(Str::from('')->isHexadecimal());
    }

    // --- Case inspection (Unicode-aware via mb_*) ---

    public function testIsLowercase(): void
    {
        $this->assertTrue(Str::from('hello')->isLowercase());
        $this->assertTrue(Str::from('hello world')->isLowercase());
        $this->assertTrue(Str::from('42')->isLowercase());
        $this->assertFalse(Str::from('Hello')->isLowercase());
        $this->assertFalse(Str::from('HELLO')->isLowercase());
        $this->assertFalse(Str::from('')->isLowercase());
    }

    public function testIsLowercaseWithUtf8(): void
    {
        $this->assertTrue(Str::from('café')->isLowercase());
        $this->assertTrue(Str::from('résumé')->isLowercase());
        $this->assertFalse(Str::from('Café')->isLowercase());
        $this->assertFalse(Str::from('RÉSUMÉ')->isLowercase());
    }

    public function testIsUppercase(): void
    {
        $this->assertTrue(Str::from('HELLO')->isUppercase());
        $this->assertTrue(Str::from('HELLO WORLD')->isUppercase());
        $this->assertTrue(Str::from('42')->isUppercase());
        $this->assertFalse(Str::from('Hello')->isUppercase());
        $this->assertFalse(Str::from('hello')->isUppercase());
        $this->assertFalse(Str::from('')->isUppercase());
    }

    public function testIsUppercaseWithUtf8(): void
    {
        $this->assertTrue(Str::from('RÉSUMÉ')->isUppercase());
        $this->assertFalse(Str::from('Résumé')->isUppercase());
        $this->assertFalse(Str::from('résumé')->isUppercase());
    }
}
