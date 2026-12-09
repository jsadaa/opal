<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

use Opal\Type\Str;
use Opal\Type\Str\Exception\ParseError;
use PHPUnit\Framework\TestCase;

final class StrConversionTest extends TestCase
{
    public function testParseBoolWithTrueString(): void
    {
        $str = Str::from('true');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithFalseString(): void
    {
        $str = Str::from('false');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertFalse($result->unwrap());
    }

    public function testParseBoolWithOneString(): void
    {
        $str = Str::from('1');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithZeroString(): void
    {
        $str = Str::from('0');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertFalse($result->unwrap());
    }

    public function testParseBoolWithCaseInsensitiveInput(): void
    {
        $str = Str::from('TRUE');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithInvalidInput(): void
    {
        $str = Str::from('maybe');
        $result = $str->parseBool();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseBoolWithEmptyString(): void
    {
        $str = Str::new();
        $result = $str->parseBool();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntNativeWithValidInput(): void
    {
        $result = Str::from('42')->parseInt();
        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testParseIntNativeWithNegativeNumber(): void
    {
        $result = Str::from('-99')->parseInt();
        $this->assertTrue($result->isOk());
        $this->assertSame(-99, $result->unwrap());
    }

    public function testParseIntNativeWithInvalidInput(): void
    {
        $result = Str::from('abc')->parseInt();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntNativeWithEmptyString(): void
    {
        $result = Str::new()->parseInt();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntNativeWithFloatString(): void
    {
        $result = Str::from('3.14')->parseInt();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntWithLeadingZerosAndSignedZero(): void
    {
        foreach ([['007', 7], ['-0', 0], ['+000', 0]] as [$value, $expected]) {
            $parsed = Str::from($value)->parseInt();

            $this->assertSame($expected, $parsed->unwrap());
        }
    }

    public function testParseIntAtIntegerBounds(): void
    {
        $max = Str::from('9223372036854775807')->parseInt();
        $min = Str::from('-9223372036854775808')->parseInt();

        $this->assertSame(\PHP_INT_MAX, $max->unwrap());
        $this->assertSame(\PHP_INT_MIN, $min->unwrap());

        foreach (['9223372036854775808', '-9223372036854775809', '00009223372036854775808'] as $value) {
            $parsed = Str::from($value)->parseInt();

            $this->assertTrue($parsed->isErr());
        }
    }

    public function testParseIntRejectsTrailingNewline(): void
    {
        $result = Str::from("42\n")->parseInt();

        $this->assertTrue($result->isErr());
        $this->assertStringContainsString('does not represent a valid integer', $result->unwrapErr()->getMessage());
    }

    public function testParseIntNativeWithPlusSign(): void
    {
        $result = Str::from('+42')->parseInt();

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testParseFloatNativeWithValidInput(): void
    {
        $result = Str::from('3.14')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(3.14, $result->unwrap());
    }

    public function testParseFloatNativeWithNegativeNumber(): void
    {
        $result = Str::from('-2.5')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(-2.5, $result->unwrap());
    }

    public function testParseFloatNativeWithIntegerString(): void
    {
        $result = Str::from('100')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(100.0, $result->unwrap());
    }

    public function testParseFloatNativeWithInvalidInput(): void
    {
        $result = Str::from('not-a-number')->parseFloat();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseFloatNativeWithEmptyString(): void
    {
        $result = Str::new()->parseFloat();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }
}
