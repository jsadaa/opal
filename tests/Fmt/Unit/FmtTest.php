<?php

declare(strict_types = 1);

namespace Opal\Tests\Fmt\Unit;

use Opal\Filesystem\Path;
use Opal\Fmt\Fmt;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Fmt::str() method.
 */
final class FmtTest extends TestCase
{
    public function testFormatPositionalSingleArg(): void
    {
        $result = Fmt::str('Hello, {}!', 'world');

        $this->assertInstanceOf(Str::class, $result);
        $this->assertSame('Hello, world!', $result->toString());
    }

    public function testFormatPositionalMultipleArgs(): void
    {
        $result = Fmt::str('{} + {} = {}', 1, 2, 3);

        $this->assertSame('1 + 2 = 3', $result->toString());
    }

    public function testFormatNamedArgs(): void
    {
        $result = Fmt::str('Hello, {name}!', name: 'Alice');

        $this->assertSame('Hello, Alice!', $result->toString());
    }

    public function testFormatMultipleNamedArgs(): void
    {
        $result = Fmt::str('{host}:{port}', host: 'localhost', port: 8080);

        $this->assertSame('localhost:8080', $result->toString());
    }

    public function testFormatMixedPositionalAndNamed(): void
    {
        $result = Fmt::str('{} at {location}', 'Event', location: 'Paris');

        $this->assertSame('Event at Paris', $result->toString());
    }

    public function testFormatWithStringableStr(): void
    {
        $str = Str::of('world');
        $result = Fmt::str('Hello, {}!', $str);

        $this->assertSame('Hello, world!', $result->toString());
    }

    public function testFormatWithStringablePath(): void
    {
        $path = Path::of('/var/www');
        $result = Fmt::str('Path: {}', $path);

        $this->assertSame('Path: /var/www', $result->toString());
    }

    public function testFormatEscapedBraces(): void
    {
        $result = Fmt::str('{{not a placeholder}}');

        $this->assertSame('{not a placeholder}', $result->toString());
    }

    public function testFormatEscapedBracesWithArgs(): void
    {
        $result = Fmt::str('{{literal}} and {}', 'value');

        $this->assertSame('{literal} and value', $result->toString());
    }

    public function testFormatBoolTrue(): void
    {
        $result = Fmt::str('Value: {}', true);

        $this->assertSame('Value: true', $result->toString());
    }

    public function testFormatBoolFalse(): void
    {
        $result = Fmt::str('Value: {}', false);

        $this->assertSame('Value: false', $result->toString());
    }

    public function testFormatNullValue(): void
    {
        $result = Fmt::str('Value: {}', null);

        $this->assertSame('Value: null', $result->toString());
    }

    public function testFormatFloatValue(): void
    {
        $result = Fmt::str('Pi: {}', 3.14);

        $this->assertSame('Pi: 3.14', $result->toString());
    }

    public function testFormatIntValue(): void
    {
        $result = Fmt::str('Count: {}', 42);

        $this->assertSame('Count: 42', $result->toString());
    }

    public function testFormatNoArgsReturnsTemplate(): void
    {
        $result = Fmt::str('No args here');

        $this->assertSame('No args here', $result->toString());
    }

    public function testFormatEmptyTemplate(): void
    {
        $result = Fmt::str('');

        $this->assertSame('', $result->toString());
    }

    public function testFormatUtf8Template(): void
    {
        $result = Fmt::str('Bonjour {} !', 'café');

        $this->assertSame('Bonjour café !', $result->toString());
    }

    public function testFormatReturnsStrInstance(): void
    {
        $result = Fmt::str('test');

        $this->assertInstanceOf(Str::class, $result);
    }

    public function testFormatTooFewPositionalArgsThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not enough positional arguments');

        Fmt::str('{} and {}', 'only one');
    }

    public function testFormatNonStringableObjectThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot format value of type');

        Fmt::str('Value: {}', new \stdClass());
    }

    public function testFormatNamedWithStringable(): void
    {
        $result = Fmt::str('File: {path}', path: Path::of('/tmp/test.txt'));

        $this->assertSame('File: /tmp/test.txt', $result->toString());
    }

    public function testFormatOnlyEscapedBracesNoArgs(): void
    {
        $result = Fmt::str('Use {{}} for placeholders');

        $this->assertSame('Use {} for placeholders', $result->toString());
    }

    public function testFormatStringArg(): void
    {
        $result = Fmt::str('Hello {}', 'world');

        $this->assertSame('Hello world', $result->toString());
    }
}
