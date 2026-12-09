<?php

declare(strict_types = 1);

namespace Opal\Tests\Io;

use Opal\Fmt\Exception\FormatError;
use Opal\Io\Exception\ReadFailed;
use Opal\Io\Exception\WriteFailed;
use Opal\Io\IO;
use Opal\Tests\RunsPhpTrait;
use Opal\Type\Unit;
use PHPUnit\Framework\TestCase;

/** fwrite(STDOUT) bypasses output buffering: what IO writes is checked in a subprocess. */
final class IOTest extends TestCase
{
    use RunsPhpTrait;

    public function testPrintlnReturnsOkWithUnit(): void
    {
        $this->runInSubprocess(
            'IO::println("Hello");',
            function(string $stdout): void {
                $this->assertSame('Hello' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnWithStrMessage(): void
    {
        $this->runInSubprocess(
            'IO::println(Str::from("Hello Str"));',
            function(string $stdout): void {
                $this->assertSame('Hello Str' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnWithFormatArgs(): void
    {
        $this->runInSubprocess(
            'IO::println("Hello, {}!", "world");',
            function(string $stdout): void {
                $this->assertSame('Hello, world!' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnWithMultipleFormatArgs(): void
    {
        $this->runInSubprocess(
            'IO::println("{} + {} = {}", 1, 2, 3);',
            function(string $stdout): void {
                $this->assertSame('1 + 2 = 3' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnWithNamedArgs(): void
    {
        $this->runInSubprocess(
            'IO::println("Hello, {name}!", name: "Alice");',
            function(string $stdout): void {
                $this->assertSame('Hello, Alice!' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnAcceptsNamedArgsCalledLikeItsParameters(): void
    {
        $this->runInSubprocess(
            'IO::println("{message} {target} {newline} {args}", message: "m", target: "t", newline: "n", args: "a");',
            function(string $stdout): void {
                $this->assertSame('m t n a' . \PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnEmptyString(): void
    {
        $this->runInSubprocess(
            'IO::println("");',
            function(string $stdout): void {
                $this->assertSame(\PHP_EOL, $stdout);
            },
        );
    }

    public function testPrintlnResultIsOk(): void
    {
        $this->runInSubprocess(
            <<<'EXPR'
            $result = IO::println('test');
            fwrite(STDERR, json_encode([
                'isOk' => $result->isOk(),
                'unwrapClass' => get_class($result->unwrap()),
            ]));
            EXPR,
            null,
            function(string $stderr): void {
                $data = \json_decode($stderr, true);
                $this->assertTrue($data['isOk']);
                $this->assertSame(Unit::class, $data['unwrapClass']);
            },
        );
    }

    public function testPrintWithoutNewline(): void
    {
        $this->runInSubprocess(
            'IO::print("Hello");',
            function(string $stdout): void {
                $this->assertSame('Hello', $stdout);
            },
        );
    }

    public function testPrintWithFormatArgs(): void
    {
        $this->runInSubprocess(
            'IO::print("Count: {}", 42);',
            function(string $stdout): void {
                $this->assertSame('Count: 42', $stdout);
            },
        );
    }

    public function testPrintResultIsOk(): void
    {
        $this->runInSubprocess(
            <<<'EXPR'
            $result = IO::print('test');
            fwrite(STDERR, json_encode([
                'isOk' => $result->isOk(),
                'unwrapClass' => get_class($result->unwrap()),
            ]));
            EXPR,
            null,
            function(string $stderr): void {
                $data = \json_decode($stderr, true);
                $this->assertTrue($data['isOk']);
                $this->assertSame(Unit::class, $data['unwrapClass']);
            },
        );
    }

    public function testEprintlnOutputsToStderr(): void
    {
        $this->runInSubprocess(
            'IO::eprintln("Error occurred");',
            null,
            function(string $stderr): void {
                $this->assertSame('Error occurred' . \PHP_EOL, $stderr);
            },
        );
    }

    public function testEprintlnWithFormatArgs(): void
    {
        $this->runInSubprocess(
            'IO::eprintln("Error: {}", "not found");',
            null,
            function(string $stderr): void {
                $this->assertSame('Error: not found' . \PHP_EOL, $stderr);
            },
        );
    }

    public function testEprintlnResultIsOk(): void
    {
        $this->runInSubprocess(
            <<<'EXPR'
            $result = IO::eprintln('test');
            fwrite(STDOUT, json_encode([
                'isOk' => $result->isOk(),
                'unwrapClass' => get_class($result->unwrap()),
            ]));
            EXPR,
            function(string $stdout): void {
                $data = \json_decode($stdout, true);
                $this->assertTrue($data['isOk']);
                $this->assertSame(Unit::class, $data['unwrapClass']);
            },
        );
    }

    public function testEprintOutputsToStderrWithoutNewline(): void
    {
        $this->runInSubprocess(
            'IO::eprint("Warning");',
            null,
            function(string $stderr): void {
                $this->assertSame('Warning', $stderr);
            },
        );
    }

    public function testEprintWithNamedArgs(): void
    {
        $this->runInSubprocess(
            'IO::eprint("Level: {level}", level: "WARN");',
            null,
            function(string $stderr): void {
                $this->assertSame('Level: WARN', $stderr);
            },
        );
    }

    public function testEprintResultIsOk(): void
    {
        $this->runInSubprocess(
            <<<'EXPR'
            $result = IO::eprint('test');
            fwrite(STDOUT, json_encode([
                'isOk' => $result->isOk(),
                'unwrapClass' => get_class($result->unwrap()),
            ]));
            EXPR,
            function(string $stdout): void {
                $data = \json_decode($stdout, true);
                $this->assertTrue($data['isOk']);
                $this->assertSame(Unit::class, $data['unwrapClass']);
            },
        );
    }

    public function testReadLineAcceptsStringPrompt(): void
    {
        // stdin is closed at once: the end of input gives Err, but the call itself must be accepted.
        $this->runInSubprocess('IO::readLine("Name: ")->unwrapErr();');
    }

    public function testReadLineReadsOneLineAtATimeWithoutItsBreak(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runPhp(<<<'PHP'
            use Opal\Io\IO;

            $first = IO::readLine('Name: ')->unwrap();
            $second = IO::readLine()->unwrap();
            $atEnd = IO::readLine()->isErr();
            echo "[{$first}][{$second}]", $atEnd ? '[end]' : '';
            PHP, stdin: "Léo\r\nlast");

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame('Name: [Léo][last][end]', $stdout);
    }

    public function testFormatErrorThrowsBeforeWriting(): void
    {
        $calls = [
            'println' => static fn() => IO::println('{} {}', 1),
            'print' => static fn() => IO::print('{} {}', 1),
            'eprintln' => static fn() => IO::eprintln('{} {}', 1),
            'eprint' => static fn() => IO::eprint('{} {}', 1),
        ];

        foreach ($calls as $method => $call) {
            try {
                $call();
                $this->fail("{$method}() did not throw");
            } catch (FormatError $e) {
                $this->assertStringContainsString('Not enough positional arguments', $e->getMessage(), $method);
            }
        }
    }

    public function testWriteFailedIsRuntimeException(): void
    {
        $error = new WriteFailed();

        $this->assertInstanceOf(\RuntimeException::class, $error);
        $this->assertSame('Failed to write to output stream', $error->getMessage());
    }

    public function testWriteFailedCustomMessage(): void
    {
        $error = new WriteFailed('Custom error');

        $this->assertSame('Custom error', $error->getMessage());
    }

    public function testReadFailedIsRuntimeException(): void
    {
        $error = new ReadFailed();

        $this->assertInstanceOf(\RuntimeException::class, $error);
        $this->assertSame('Failed to read from input stream', $error->getMessage());
    }

    public function testReadFailedCustomMessage(): void
    {
        $error = new ReadFailed('Custom read error');

        $this->assertSame('Custom read error', $error->getMessage());
    }

    public function testWritesOutsideCli(): void
    {
        $this->runInSubprocess(
            'IO::print("out"); IO::eprint("err");',
            function(string $stdout): void {
                $this->assertSame('out', $stdout);
            },
            function(string $stderr): void {
                $this->assertSame('err', $stderr);
            },
            $this->phpCgi(),
        );
    }

    /**
     * Runs an IO expression in a subprocess and asserts on its stdout and stderr.
     *
     * @param string $expression PHP statements using IO:: (with their semicolon)
     * @param (\Closure(string): void)|null $assertStdout
     * @param (\Closure(string): void)|null $assertStderr
     * @param list<string> $php Command that runs the script
     */
    private function runInSubprocess(string $expression, ?\Closure $assertStdout = null, ?\Closure $assertStderr = null, array $php = ['php']): void
    {
        [$exitCode, $stdout, $stderr] = $this->runPhp("use Opal\\Io\\IO;\nuse Opal\\Type\\Str;\n{$expression}", $php);
        $this->assertSame(0, $exitCode, "Subprocess failed with stderr: {$stderr}");

        if ($assertStdout !== null) {
            $assertStdout($stdout);
        }

        if ($assertStderr !== null) {
            $assertStderr($stderr);
        }
    }
}
