<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Str;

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

    public function testCreateStrFromStr(): void
    {
        $str = Str::from('abc');

        $this->assertSame($str, Str::from($str));
    }

    public function testCreateStrFromAscii(): void
    {
        $str = Str::from('Hello world');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Hello world', $str->toString());
        $this->assertTrue($str->isAscii());
    }

    public function testCreateStrFromUtf8WithAccents(): void
    {
        $str = Str::from('Héllö wörld');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Héllö wörld', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithEmojis(): void
    {
        $str = Str::from('Hello 🌍 world 😊');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('Hello 🌍 world 😊', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithChinese(): void
    {
        $str = Str::from('你好世界');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('你好世界', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrFromUtf8WithArabic(): void
    {
        $str = Str::from('مرحبا بالعالم');

        $this->assertFalse($str->isEmpty());
        $this->assertSame('مرحبا بالعالم', $str->toString());
        $this->assertFalse($str->isAscii());
    }

    public function testCreateStrWithExplicitEncoding(): void
    {
        $iso8859String = \mb_convert_encoding('Héllö wörld', 'ISO-8859-1', 'UTF-8');

        $str = Str::from($iso8859String)
            ->forceUtf8('ISO-8859-1')
            ->unwrap();

        $this->assertSame('Héllö wörld', $str->toString());
    }

    public function testForceUtf8WithInvalidSourceReturnsInvalidSourceCharacters(): void
    {
        foreach (['ASCII', 'UTF-8'] as $encoding) {
            $result = Str::from("caf\xE9")->forceUtf8($encoding);

            $this->assertInstanceOf(InvalidSourceCharacters::class, $result->unwrapErr(), $encoding);
            $this->assertSame("String is not valid $encoding", $result->unwrapErr()->getMessage());
        }
    }

    public function testForceUtf8WithUnknownEncodingReturnsUnknownEncoding(): void
    {
        foreach (["caf\xE9", ''] as $value) {
            $result = Str::from($value)->forceUtf8('FOO-BAR');

            $this->assertInstanceOf(UnknownEncoding::class, $result->unwrapErr());
            $this->assertSame('Unknown encoding: FOO-BAR', $result->unwrapErr()->getMessage());
        }
    }

    public function testForceUtf8AcceptsEncodingAlias(): void
    {
        $converted = Str::from("caf\xE9")->forceUtf8('latin1');

        $this->assertSame('café', $converted->unwrap()->toString());
    }

    public function testForceUtf8KeepsValidUtf8(): void
    {
        foreach (['café', ''] as $value) {
            $converted = Str::from($value)
                ->forceUtf8()
                ->unwrap()
                ->toString();

            $this->assertSame($value, $converted);
        }
    }

    public function testForceUtf8DetectsTheSourceEncoding(): void
    {
        $converted = Str::from("caf\xE9")
            ->forceUtf8()
            ->unwrap()
            ->toString();

        $this->assertSame('café', $converted);
    }

    public function testForceUtf8StripsTheBom(): void
    {
        foreach ([null, 'UTF-8'] as $encoding) {
            $converted = Str::from("\xEF\xBB\xBFcafé")
                ->forceUtf8($encoding)
                ->unwrap()
                ->toString();

            $this->assertSame('café', $converted);
        }
    }

    public function testForceUtf8TakesTheBomAsUtf8(): void
    {
        $result = Str::from("\xEF\xBB\xBFcaf\xE9")->forceUtf8();

        $this->assertInstanceOf(InvalidSourceCharacters::class, $result->unwrapErr());
        $this->assertSame('String is not valid UTF-8', $result->unwrapErr()->getMessage());
    }

    public function testCreateStrFromUtf8WithBom(): void
    {
        $bomString = "\xEF\xBB\xBFHello world";

        $str = Str::from($bomString);

        $this->assertStringEndsWith('Hello world', $str->toString());
    }

    public function testStringConversion(): void
    {
        $str = Str::from('Hello world');

        $this->assertSame('Hello world', (string) $str);
    }

    public function testCreateStrFromEmptyString(): void
    {
        $str = Str::from('');

        $this->assertTrue($str->isEmpty());
        $this->assertSame('', $str->toString());
    }
}
