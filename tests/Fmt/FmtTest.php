<?php

declare(strict_types = 1);

namespace Opal\Tests\Fmt;

use Opal\Filesystem\Path;
use Opal\Fmt\Exception\FormatError;
use Opal\Fmt\Fmt;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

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
        $str = Str::from('world');
        $result = Fmt::str('Hello, {}!', $str);

        $this->assertSame('Hello, world!', $result->toString());
    }

    public function testFormatWithStringablePath(): void
    {
        $path = Path::from('/var/www');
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
        $result = Fmt::str('File: {path}', path: Path::from('/tmp/test.txt'));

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

    public function testTryStrWithValidArgsReturnsOk(): void
    {
        $result = Fmt::tryStr('Hello, {}!', 'world');

        $this->assertTrue($result->isOk());
        $this->assertSame('Hello, world!', $result->unwrap()->toString());
    }

    public function testTryStrWithNamedArgsReturnsOk(): void
    {
        $result = Fmt::tryStr('{greeting}, {name}!', greeting: 'Hi', name: 'Alice');

        $this->assertTrue($result->isOk());
        $this->assertSame('Hi, Alice!', $result->unwrap()->toString());
    }

    public function testTryStrWithTooFewArgsReturnsErr(): void
    {
        $result = Fmt::tryStr('{} and {}', 'only one');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FormatError::class, $result->unwrapErr());
        $this->assertStringContainsString('Not enough positional arguments', $result->unwrapErr()->getMessage());
    }

    public function testTryStrWithNonStringableObjectReturnsErr(): void
    {
        $result = Fmt::tryStr('Value: {}', new \stdClass());

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FormatError::class, $result->unwrapErr());
        $this->assertStringContainsString('Cannot format value of type', $result->unwrapErr()->getMessage());
    }

    public function testTryStrWithNonStringableNamedArgReturnsErr(): void
    {
        $result = Fmt::tryStr('Value: {val}', val: new \stdClass());

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FormatError::class, $result->unwrapErr());
    }

    public function testTryStrWithEscapedBracesReturnsOk(): void
    {
        $result = Fmt::tryStr('{{literal}} and {}', 'value');

        $this->assertTrue($result->isOk());
        $this->assertSame('{literal} and value', $result->unwrap()->toString());
    }

    public function testFormatDoesNotRescanInsertedValues(): void
    {
        $this->assertSame('a{}b: 42', Fmt::str('{name}: {}', 42, name: 'a{}b')->toString());
        $this->assertSame('{b} X', Fmt::str('{a} {b}', a: '{b}', b: 'X')->toString());
        $this->assertSame('{{}}', Fmt::str('{}', '{{}}')->toString());
    }

    public function testFormatUnknownNamedPlaceholderThrows(): void
    {
        $this->expectException(FormatError::class);
        $this->expectExceptionMessage('No argument for the placeholder {nmae}');

        Fmt::str('Hello, {nmae}!', name: 'Alice');
    }

    public function testTryStrWithUnknownNamedPlaceholderReturnsErr(): void
    {
        $result = Fmt::tryStr('{} {missing}', 1);

        $this->assertInstanceOf(FormatError::class, $result->unwrapErr());
        $this->assertSame('No argument for the placeholder {missing}', $result->unwrapErr()->getMessage());
    }

    public function testFormatKeepsBracesAroundNonIdentifiersAsText(): void
    {
        $this->assertSame('{"id": 7}', Fmt::str('{"id": {}}', 7)->toString());
        $this->assertSame('{ x } {0} {a-b}', Fmt::str('{ x } {0} {a-b}')->toString());
    }

    public function testFormatNamedPlaceholderWithNonAsciiIdentifier(): void
    {
        $this->assertSame('Léo', Fmt::str('{prénom}', prénom: 'Léo')->toString());
    }

    public function testFormatNamedNullValue(): void
    {
        $this->assertSame('Value: null', Fmt::str('Value: {v}', v: null)->toString());
    }

    public function testFormatIgnoresExtraArguments(): void
    {
        $this->assertSame('1', Fmt::str('{}', 1, 2, unused: 3)->toString());
    }

    public function testTryStrReportsTheFirstError(): void
    {
        $result = Fmt::tryStr('{missing} {}');

        $this->assertSame('No argument for the placeholder {missing}', $result->unwrapErr()->getMessage());
    }
}
