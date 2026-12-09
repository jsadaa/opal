<?php

declare(strict_types = 1);

namespace Opal\Tests\Io\Unit;

use Opal\Fmt\Exception\FormatError;
use Opal\Io\Exception\ReadFailed;
use Opal\Io\Exception\WriteFailed;
use Opal\Io\IO;
use Opal\Type\Unit;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the IO module.
 *
 * Note: fwrite(STDOUT) bypasses PHP's output buffering, so stdout content
 * is verified via a subprocess. Return types and formatting are tested directly.
 */
final class IOTest extends TestCase
{
    // --- println ---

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
            'IO::println(Str::of("Hello Str"));',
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

    // --- print ---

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

    // --- eprintln ---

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

    // --- eprint ---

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

    // --- readLine ---

    public function testReadLineAcceptsStringPrompt(): void
    {
        // stdin is closed at once: the end of input gives Err, but the call itself must be accepted.
        $this->runInSubprocess('IO::readLine("Name: ")->unwrapErr();');
    }

    // --- Format errors ---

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

    // --- Error classes ---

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

    // --- Outside the CLI SAPI ---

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

    // --- Helper ---

    /** @return list<string> */
    private function phpCgi(): array
    {
        $cgi = \dirname(\PHP_BINARY) . '/php-cgi';

        if (!\is_executable($cgi)) {
            $this->markTestSkipped('php-cgi is not installed next to ' . \PHP_BINARY);
        }

        // -q: no CGI headers in the output
        return [$cgi, '-q'];
    }

    /**
     * Run an IO expression in a subprocess and assert on captured stdout/stderr.
     *
     * @param string $expression PHP expression using IO:: (must include trailing semicolon)
     * @param (\Closure(string): void)|null $assertStdout Assertion on stdout content
     * @param (\Closure(string): void)|null $assertStderr Assertion on stderr content
     * @param list<string> $php Command that runs the script
     */
    private function runInSubprocess(string $expression, ?\Closure $assertStdout = null, ?\Closure $assertStderr = null, array $php = ['php']): void
    {
        // Not vendor/autoload.php: amphp/byte-stream, a Psalm dependency, defines STDOUT outside the CLI.
        $src = \realpath(__DIR__ . '/../../../src');

        $script = \tempnam(\sys_get_temp_dir(), 'io_test_');
        $this->assertIsString($script);

        \file_put_contents($script, <<<PHP
            <?php
            spl_autoload_register(static function (string \$class): void {
                if (str_starts_with(\$class, 'Opal\\\\')) {
                    require '{$src}/' . str_replace('\\\\', '/', substr(\$class, 5)) . '.php';
                }
            });
            use Opal\\Io\\IO;
            use Opal\\Type\\Str;
            {$expression}
            PHP);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = \proc_open([...$php, $script], $descriptors, $pipes);
        $this->assertIsResource($process);

        \fclose($pipes[0]);
        $stdout = \stream_get_contents($pipes[1]);
        $stderr = \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        $exitCode = \proc_close($process);
        @\unlink($script);
        $this->assertSame(0, $exitCode, "Subprocess failed with stderr: {$stderr}");

        if ($assertStdout !== null) {
            $this->assertIsString($stdout);
            $assertStdout($stdout);
        }

        if ($assertStderr !== null) {
            $this->assertIsString($stderr);
            $assertStderr($stderr);
        }
    }
}
