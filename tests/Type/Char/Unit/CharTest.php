<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Char\Unit;

use Opal\Type\Char;
use Opal\Type\Char\Exception\InvalidCharacter;
use PHPUnit\Framework\TestCase;

class CharTest extends TestCase
{
    // -- Factory --

    public function testFromAscii(): void
    {
        $char = Char::from('A');
        $this->assertSame('A', $char->toString());
    }

    public function testFromMultibyte(): void
    {
        $char = Char::from('é');
        $this->assertSame('é', $char->toString());
    }

    public function testFromEmoji(): void
    {
        $char = Char::from('🎉');
        $this->assertSame('🎉', $char->toString());
    }

    public function testFromCjk(): void
    {
        $char = Char::from('中');
        $this->assertSame('中', $char->toString());
    }

    public function testFromEmptyStringThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Char::from('');
    }

    public function testFromMultiCharThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Char::from('AB');
    }

    public function testFromMultibyteMultiCharThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Char::from('éà');
    }

    public function testFromInvalidUtf8Throws(): void
    {
        $this->expectException(InvalidCharacter::class);
        Char::from("\xff");
    }

    // -- fromDigit --

    public function testTryFrom(): void
    {
        $this->assertSame('é', Char::tryFrom('é')->unwrap()->toString());

        foreach (['', 'ab', "\xff"] as $value) {
            $this->assertInstanceOf(InvalidCharacter::class, Char::tryFrom($value)->unwrapErr());
        }
    }

    public function testFromDigitValid(): void
    {
        for ($i = 0; $i <= 9; $i++) {
            $char = Char::fromDigit($i);
            $this->assertSame((string) $i, $char->toString());
        }
    }

    // -- Classification (Unicode-aware) --

    public function testIsAlphabeticAscii(): void
    {
        $this->assertTrue(Char::from('A')->isAlphabetic());
        $this->assertTrue(Char::from('z')->isAlphabetic());
        $this->assertFalse(Char::from('5')->isAlphabetic());
        $this->assertFalse(Char::from('!')->isAlphabetic());
    }

    public function testIsAlphabeticUnicode(): void
    {
        $this->assertTrue(Char::from('é')->isAlphabetic());
        $this->assertTrue(Char::from('Ö')->isAlphabetic());
        $this->assertTrue(Char::from('中')->isAlphabetic());
    }

    public function testIsDigitAscii(): void
    {
        $this->assertTrue(Char::from('5')->isDigit());
        $this->assertTrue(Char::from('0')->isDigit());
        $this->assertFalse(Char::from('A')->isDigit());
    }

    public function testIsDigitUnicode(): void
    {
        // Arabic-Indic digit three (U+0663)
        $this->assertTrue(Char::from("\u{0663}")->isDigit());
    }

    public function testIsAlphanumeric(): void
    {
        $this->assertTrue(Char::from('A')->isAlphanumeric());
        $this->assertTrue(Char::from('5')->isAlphanumeric());
        $this->assertTrue(Char::from('é')->isAlphanumeric());
        $this->assertFalse(Char::from('!')->isAlphanumeric());
    }

    public function testIsWhitespaceAscii(): void
    {
        $this->assertTrue(Char::from(' ')->isWhitespace());
        $this->assertTrue(Char::from("\t")->isWhitespace());
        $this->assertTrue(Char::from("\n")->isWhitespace());
        $this->assertFalse(Char::from('A')->isWhitespace());
    }

    public function testIsWhitespaceUnicode(): void
    {
        // Em space (U+2003) is Unicode whitespace
        $this->assertTrue(Char::from("\u{2003}")->isWhitespace());
        // Non-breaking space (U+00A0) is NOT whitespace under ICU rules
        $this->assertFalse(Char::from("\u{00A0}")->isWhitespace());
    }

    public function testIsLowercase(): void
    {
        $this->assertTrue(Char::from('a')->isLowercase());
        $this->assertTrue(Char::from('é')->isLowercase());
        $this->assertFalse(Char::from('A')->isLowercase());
        $this->assertFalse(Char::from('É')->isLowercase());
        $this->assertFalse(Char::from('5')->isLowercase());
    }

    public function testIsUppercase(): void
    {
        $this->assertTrue(Char::from('A')->isUppercase());
        $this->assertTrue(Char::from('É')->isUppercase());
        $this->assertFalse(Char::from('a')->isUppercase());
        $this->assertFalse(Char::from('é')->isUppercase());
        $this->assertFalse(Char::from('5')->isUppercase());
    }

    public function testIsPunctuation(): void
    {
        $this->assertTrue(Char::from('!')->isPunctuation());
        $this->assertTrue(Char::from('.')->isPunctuation());
        $this->assertTrue(Char::from(',')->isPunctuation());
        $this->assertFalse(Char::from('A')->isPunctuation());
    }

    public function testIsControl(): void
    {
        $this->assertTrue(Char::from("\x00")->isControl());
        $this->assertTrue(Char::from("\x1F")->isControl());
        $this->assertFalse(Char::from('A')->isControl());
    }

    public function testIsPrintable(): void
    {
        $this->assertTrue(Char::from('A')->isPrintable());
        $this->assertTrue(Char::from('é')->isPrintable());
        $this->assertTrue(Char::from(' ')->isPrintable());
        $this->assertFalse(Char::from("\x00")->isPrintable());
    }

    public function testIsHexadecimal(): void
    {
        $this->assertTrue(Char::from('0')->isHexadecimal());
        $this->assertTrue(Char::from('9')->isHexadecimal());
        $this->assertTrue(Char::from('a')->isHexadecimal());
        $this->assertTrue(Char::from('F')->isHexadecimal());
        $this->assertFalse(Char::from('G')->isHexadecimal());
        $this->assertFalse(Char::from('z')->isHexadecimal());
    }

    public function testIsAscii(): void
    {
        $this->assertTrue(Char::from('A')->isAscii());
        $this->assertTrue(Char::from('0')->isAscii());
        $this->assertTrue(Char::from(' ')->isAscii());
        $this->assertFalse(Char::from('é')->isAscii());
        $this->assertFalse(Char::from('中')->isAscii());
        $this->assertFalse(Char::from('🎉')->isAscii());
    }

    // -- Conversion --

    public function testToUppercase(): void
    {
        $this->assertSame('A', Char::from('a')->toUppercase()->toString());
        $this->assertSame('É', Char::from('é')->toUppercase()->toString());
        $this->assertSame('Ö', Char::from('ö')->toUppercase()->toString());
    }

    public function testToLowercase(): void
    {
        $this->assertSame('a', Char::from('A')->toLowercase()->toString());
        $this->assertSame('é', Char::from('É')->toLowercase()->toString());
        $this->assertSame('ö', Char::from('Ö')->toLowercase()->toString());
    }

    public function testCaseMappingKeepsOneCodePoint(): void
    {
        $this->assertSame('ß', Char::from('ß')->toUppercase()->toString());
        $this->assertSame('ﬁ', Char::from('ﬁ')->toUppercase()->toString());
        $this->assertSame('i', Char::from('İ')->toLowercase()->toString());
    }

    // -- toString / __toString --

    public function testToStringMethod(): void
    {
        $char = Char::from('X');
        $this->assertSame('X', $char->toString());
        $this->assertSame('X', (string) $char);
    }

    public function testToStringMultibyte(): void
    {
        $char = Char::from('é');
        $this->assertSame('é', $char->toString());
        $this->assertSame('é', (string) $char);
    }
}
