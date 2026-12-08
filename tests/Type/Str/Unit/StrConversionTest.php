<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;

use Opal\Type\Str;
use Opal\Type\Str\Exception\ParseError;
use PHPUnit\Framework\TestCase;

final class StrConversionTest extends TestCase
{
    public function testParseBoolWithTrueString(): void
    {
        $str = Str::of('true');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithFalseString(): void
    {
        $str = Str::of('false');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertFalse($result->unwrap());
    }

    public function testParseBoolWithOneString(): void
    {
        $str = Str::of('1');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithZeroString(): void
    {
        $str = Str::of('0');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertFalse($result->unwrap());
    }

    public function testParseBoolWithCaseInsensitiveInput(): void
    {
        $str = Str::of('TRUE');
        $result = $str->parseBool();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap());
    }

    public function testParseBoolWithInvalidInput(): void
    {
        $str = Str::of('maybe');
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

    // -- parseInt (native int bridge) --

    public function testParseIntNativeWithValidInput(): void
    {
        $result = Str::of('42')->parseInt();
        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testParseIntNativeWithNegativeNumber(): void
    {
        $result = Str::of('-99')->parseInt();
        $this->assertTrue($result->isOk());
        $this->assertSame(-99, $result->unwrap());
    }

    public function testParseIntNativeWithInvalidInput(): void
    {
        $result = Str::of('abc')->parseInt();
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
        $result = Str::of('3.14')->parseInt();
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntWithLeadingZerosAndSignedZero(): void
    {
        $this->assertSame(7, Str::of('007')->parseInt()->unwrap());
        $this->assertSame(0, Str::of('-0')->parseInt()->unwrap());
        $this->assertSame(0, Str::of('+000')->parseInt()->unwrap());
    }

    public function testParseIntAtIntegerBounds(): void
    {
        $this->assertSame(\PHP_INT_MAX, Str::of('9223372036854775807')->parseInt()->unwrap());
        $this->assertSame(\PHP_INT_MIN, Str::of('-9223372036854775808')->parseInt()->unwrap());
        $this->assertTrue(Str::of('9223372036854775808')->parseInt()->isErr());
        $this->assertTrue(Str::of('-9223372036854775809')->parseInt()->isErr());
        $this->assertTrue(Str::of('00009223372036854775808')->parseInt()->isErr());
    }

    public function testParseIntRejectsTrailingNewline(): void
    {
        $result = Str::of("42\n")->parseInt();

        $this->assertTrue($result->isErr());
        $this->assertStringContainsString('does not represent a valid integer', $result->unwrapErr()->getMessage());
    }

    public function testParseIntNativeWithPlusSign(): void
    {
        $result = Str::of('+42')->parseInt();

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    // -- parseFloat (native float bridge) --

    public function testParseFloatNativeWithValidInput(): void
    {
        $result = Str::of('3.14')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(3.14, $result->unwrap());
    }

    public function testParseFloatNativeWithNegativeNumber(): void
    {
        $result = Str::of('-2.5')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(-2.5, $result->unwrap());
    }

    public function testParseFloatNativeWithIntegerString(): void
    {
        $result = Str::of('100')->parseFloat();
        $this->assertTrue($result->isOk());
        $this->assertSame(100.0, $result->unwrap());
    }

    public function testParseFloatNativeWithInvalidInput(): void
    {
        $result = Str::of('not-a-number')->parseFloat();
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
