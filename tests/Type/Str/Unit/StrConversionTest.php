<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;

use Opal\Type\Str;
use Opal\Type\Str\Exception\ParseError;
use PHPUnit\Framework\TestCase;

final class StrConversionTest extends TestCase
{
    public function testParseIntWithValidInput(): void
    {
        $str = Str::of('123');
        $result = $str->parseInteger();

        $this->assertTrue($result->isOk());
        $this->assertSame(123, $result->unwrap()->toInt());
    }

    public function testParseIntWithNegativeNumber(): void
    {
        $str = Str::of('-123');
        $result = $str->parseInteger();

        $this->assertTrue($result->isOk());
        $this->assertSame(-123, $result->unwrap()->toInt());
    }

    public function testParseIntWithInvalidInput(): void
    {
        $str = Str::of('123abc');
        $result = $str->parseInteger();

        $this->assertTrue($result->isErr());
    }

    public function testParseIntWithEmptyString(): void
    {
        $str = Str::new();
        $result = $str->parseInteger();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntWithFloatString(): void
    {
        $str = Str::of('123.45');
        $result = $str->parseInteger();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseIntegerWithPlusSign(): void
    {
        $result = Str::of('+42')->parseInteger();

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap()->toInt());
    }

    public function testParseFloatWithValidInput(): void
    {
        $str = Str::of('123.45');
        $result = $str->parseDouble();

        $this->assertTrue($result->isOk());
        $this->assertSame(123.45, $result->unwrap()->toFloat());
    }

    public function testParseFloatWithNegativeNumber(): void
    {
        $str = Str::of('-123.45');
        $result = $str->parseDouble();

        $this->assertTrue($result->isOk());
        $this->assertSame(-123.45, $result->unwrap()->toFloat());
    }

    public function testParseFloatWithIntegerString(): void
    {
        $str = Str::of('123');
        $result = $str->parseDouble();

        $this->assertTrue($result->isOk());
        $this->assertSame(123.0, $result->unwrap()->toFloat());
    }

    public function testParseFloatWithInvalidInput(): void
    {
        $str = Str::of('123.45abc');
        $result = $str->parseDouble();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

    public function testParseFloatWithEmptyString(): void
    {
        $str = Str::new();
        $result = $str->parseDouble();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ParseError::class, $result->unwrapErr());
    }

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
