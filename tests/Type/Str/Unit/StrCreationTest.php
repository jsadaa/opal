<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str\Unit;

use Opal\Type\Str;
use Opal\Type\Str\Exception\InvalidSourceCharacters;
use Opal\Type\Str\Exception\UnknownEncoding;
use PHPUnit\Framework\TestCase;

final class StrCreationTest extends TestCase
{
    public function testCreateEmptyStr(): void
    {
        $str = Str::new();

        $this->assertTrue($str->isEmpty());
        $this->assertSame('', $str->toString());
    }

    public function testCreateStrFromAscii(): void
    {
        $str = Str::of('Hello world');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Hello world', $str->toString());
        $this->assertTrue($str->isAscii());
    }

    public function testCreateStrFromUtf8WithAccents(): void
    {
        $str = Str::of('Héllö wörld');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Héllö wörld', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithEmojis(): void
    {
        $str = Str::of('Hello 🌍 world 😊');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Hello 🌍 world 😊', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithChinese(): void
    {
        $str = Str::of('你好世界');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('你好世界', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithArabic(): void
    {
        $str = Str::of('مرحبا بالعالم');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('مرحبا بالعالم', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrWithExplicitEncoding(): void
    {
        $iso8859String = \mb_convert_encoding('Héllö wörld', 'ISO-8859-1', 'UTF-8');

        $str = Str::of($iso8859String)->forceUtf8('ISO-8859-1')->unwrap();

        $this->assertSame('Héllö wörld', $str->toString());
    }

    public function testForceUtf8WithInvalidSourceReturnsInvalidSourceCharacters(): void
    {
        foreach (['ASCII', 'UTF-8'] as $encoding) {
            $result = Str::of("caf\xE9")->forceUtf8($encoding);

            $this->assertInstanceOf(InvalidSourceCharacters::class, $result->unwrapErr(), $encoding);
            $this->assertSame("String is not valid $encoding", $result->unwrapErr()->getMessage());
        }
    }

    public function testForceUtf8WithUnknownEncodingReturnsUnknownEncoding(): void
    {
        foreach (["caf\xE9", ''] as $value) {
            $result = Str::of($value)->forceUtf8('FOO-BAR');

            $this->assertInstanceOf(UnknownEncoding::class, $result->unwrapErr());
            $this->assertSame('Unknown encoding: FOO-BAR', $result->unwrapErr()->getMessage());
        }
    }

    public function testForceUtf8AcceptsEncodingAlias(): void
    {
        $this->assertSame('café', Str::of("caf\xE9")->forceUtf8('latin1')->unwrap()->toString());
    }

    public function testCreateStrFromUtf8WithBom(): void
    {
        $bomString = "\xEF\xBB\xBFHello world";

        $str = Str::of($bomString);

        $this->assertStringEndsWith('Hello world', $str->toString());
    }

    public function testStringConversion(): void
    {
        $str = Str::of('Hello world');

        $this->assertSame('Hello world', (string) $str);
    }

    public function testCreateStrFromEmptyString(): void
    {
        $str = Str::of('');

        $this->assertTrue($str->isEmpty());
        $this->assertSame('', $str->toString());
    }
}
