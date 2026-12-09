<?php

declare(strict_types = 1);

namespace Opal\Tests\Process\Unit;

use Opal\Process\Command;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\PipelineSpawnNotAllowed;
use Opal\Process\Exception\ProcessFailed;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Process\Process;
use Opal\Process\ProcessBuilder;
use Opal\Process\StreamDescriptor;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;
use Time\Duration;

class ProcessTest extends TestCase
{
    // ── ProcessBuilder ──────────────────────────────────────────

    public function testProcessBuilderSpawn(): void
    {
        $process = ProcessBuilder::of('echo')
            ->withArg('hello')
            ->spawn();

        $this->assertTrue($process->isOk());
        $this->assertInstanceOf(Process::class, $process->unwrap());

        $output = $process->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("hello\n", $output->unwrap()->stdout()->toString());
    }

    public function testProcessBuilderEmptyCommandReturnsError(): void
    {
        $result = ProcessBuilder::of('')->spawn();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidCommand::class, $result->unwrapErr());
    }

    public function testProcessBuilderInvalidWorkingDirectoryReturnsError(): void
    {
        $result = ProcessBuilder::of('echo')
            ->withWorkingDirectory('/nonexistent/path/that/does/not/exist')
            ->spawn();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidWorkingDirectory::class, $result->unwrapErr());
    }

    public function testProcessBuilderUnknownCommandReturnsErrorWithoutWarning(): void
    {
        $warnings = [];
        $reporting = \error_reporting();
        // A warning under @ runs with a lowered error_reporting(): handlers that turn warnings into exceptions skip it.
        \set_error_handler(static function(int $level, string $message) use (&$warnings, $reporting): bool {
            if (\error_reporting() === $reporting) {
                $warnings[] = $message;
            }

            return true;
        });

        try {
            $result = ProcessBuilder::of('opal-command-that-does-not-exist')->spawn();
        } finally {
            \restore_error_handler();
        }

        $this->assertInstanceOf(ProcessSpawnFailed::class, $result->unwrapErr());
        $this->assertSame([], $warnings);
    }

    public function testProcessBuilderWithMultipleArgs(): void
    {
        $result = ProcessBuilder::of('echo')
            ->withArgs(['-n', 'hello world'])
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals('hello world', $output->unwrap()->stdout()->toString());
    }

    public function testProcessBuilderWithWorkingDirectory(): void
    {
        $result = ProcessBuilder::of('pwd')
            ->withWorkingDirectory('/tmp')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());

        $path = \realpath('/tmp');
        $this->assertEquals($path . "\n", $output->unwrap()->stdout()->toString());
    }

    public function testProcessBuilderWithEnvironmentVariable(): void
    {
        $result = ProcessBuilder::of('sh')
            ->withArgs(['-c', 'echo $MY_TEST_VAR'])
            ->withEnv('MY_TEST_VAR', 'test_value')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("test_value\n", $output->unwrap()->stdout()->toString());
    }

    public function testProcessBuilderClearEnv(): void
    {
        $result = ProcessBuilder::of('env')
            ->clearEnv()
            ->withEnv('ONLY_THIS', 'var')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("ONLY_THIS=var\n", $output->unwrap()->stdout()->toString());
    }

    public function testProcessBuilderInheritEnvFalse(): void
    {
        $result = ProcessBuilder::of('env')
            ->withoutInheritEnv()
            ->withEnv('A', '1')
            ->withEnv('B', '2')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());

        $lines = \explode("\n", \trim($output->unwrap()->stdout()->toString()));
        \sort($lines);
        $this->assertEquals(['A=1', 'B=2'], $lines);
    }

    // ── Process ─────────────────────────────────────────────────

    public function testProcessStatus(): void
    {
        $process = ProcessBuilder::of('sleep')
            ->withArg('10')
            ->spawn()
            ->unwrap();

        $this->assertTrue($process->isRunning());
        $process->kill();

        \usleep(100000); // 100ms
        $this->assertFalse($process->isRunning());
        $process->close();
    }

    public function testProcessPid(): void
    {
        $process = ProcessBuilder::of('echo')
            ->withArg('test')
            ->spawn()
            ->unwrap();

        $pid = $process->pid();
        $this->assertTrue($pid->isOk());
        $this->assertGreaterThan(0, $pid->unwrap());
        $process->close();
    }

    public function testProcessWaitWithTimeout(): void
    {
        $process = ProcessBuilder::of('echo')
            ->withArg('fast')
            ->spawn()
            ->unwrap();

        $status = $process->wait(Duration::fromSeconds(5));
        $this->assertTrue($status->isOk());
        $this->assertTrue($status->unwrap()->isSuccess());
        $process->close();
    }

    public function testProcessWaitTimeoutExceeded(): void
    {
        $process = ProcessBuilder::of('sleep')
            ->withArg('60')
            ->spawn()
            ->unwrap();

        $status = $process->wait(Duration::fromMilliseconds(50));
        $this->assertTrue($status->isErr());
        $this->assertInstanceOf(ProcessTimeout::class, $status->unwrapErr());

        $process->kill(9);
        $process->close();
    }

    public function testNegativeTimeoutExpiresAtOnce(): void
    {
        $process = ProcessBuilder::of('sleep')
            ->withArg('60')
            ->spawn()
            ->unwrap();

        // Far enough back to land before the Unix epoch, where a wall-clock deadline cannot exist.
        $timeout = Duration::fromSeconds(3_000_000_000)->negate();

        $this->assertInstanceOf(ProcessTimeout::class, $process->wait($timeout)->unwrapErr());
        $this->assertInstanceOf(ProcessTimeout::class, $process->output($timeout)->unwrapErr());

        $process->close();
    }

    public function testProcessKill(): void
    {
        $process = ProcessBuilder::of('sleep')
            ->withArg('60')
            ->spawn()
            ->unwrap();

        $this->assertTrue($process->isRunning());

        $result = $process->kill();
        $this->assertTrue($result->isOk());

        \usleep(100000); // 100ms
        $this->assertFalse($process->isRunning());
        $process->close();
    }

    public function testProcessReadStdout(): void
    {
        $process = ProcessBuilder::of('echo')
            ->withArg('hello stdout')
            ->spawn()
            ->unwrap();

        \usleep(100000); // 100ms - let process finish

        $result = $process->readStdout();
        $this->assertTrue($result->isOk());
        $this->assertEquals("hello stdout\n", $result->unwrap()->toString());
        $process->close();
    }

    public function testProcessReadStderr(): void
    {
        $process = ProcessBuilder::of('sh')
            ->withArgs(['-c', 'echo error >&2'])
            ->spawn()
            ->unwrap();

        \usleep(100000); // 100ms

        $result = $process->readStderr();
        $this->assertTrue($result->isOk());
        $this->assertEquals("error\n", $result->unwrap()->toString());
        $process->close();
    }

    public function testProcessOutput(): void
    {
        $process = ProcessBuilder::of('echo')
            ->withArg('output test')
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertTrue($output->unwrap()->isSuccess());
        $this->assertEquals("output test\n", $output->unwrap()->stdout()->toString());
        $this->assertEquals('', $output->unwrap()->stderr()->toString());
        $process->close();
    }

    public function testProcessOutputTimeout(): void
    {
        $process = ProcessBuilder::of('sleep')
            ->withArg('60')
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromMilliseconds(100));
        $this->assertTrue($output->isErr());
        $this->assertInstanceOf(ProcessTimeout::class, $output->unwrapErr());
        $process->close();
    }

    public function testProcessOutputWithStderr(): void
    {
        $process = ProcessBuilder::of('sh')
            ->withArgs(['-c', 'echo out && echo err >&2'])
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("out\n", $output->unwrap()->stdout()->toString());
        $this->assertEquals("err\n", $output->unwrap()->stderr()->toString());
        $process->close();
    }

    public function testStdinWriterWithoutStdinPipe(): void
    {
        $process = ProcessBuilder::of('true')
            ->withStdin(StreamDescriptor::null())
            ->spawn()
            ->unwrap();

        $this->assertInstanceOf(StreamWriteFailed::class, $process->stdinWriter()->unwrapErr());
        $this->assertInstanceOf(StreamWriteFailed::class, $process->writeStdin('ignored')->unwrapErr());

        $process->close();
    }

    public function testProcessWriteStdin(): void
    {
        $process = ProcessBuilder::of('cat')
            ->spawn()
            ->unwrap();

        $writeResult = $process->writeStdin('hello from stdin');
        $this->assertTrue($writeResult->isOk());

        // Close stdin to signal EOF to cat
        $stdin = $process->stdin();

        if ($stdin->isSome()) {
            $s = $stdin->unwrap();
            \fclose($s);
        }

        // Wait and read output
        $process->wait(Duration::fromSeconds(5));
        $output = $process->readStdout();
        $this->assertTrue($output->isOk());
        $this->assertEquals('hello from stdin', $output->unwrap()->toString());
        $process->close();
    }

    public function testProcessExitCode(): void
    {
        $process = ProcessBuilder::of('sh')
            ->withArgs(['-c', 'exit 42'])
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertTrue($output->unwrap()->isFailure());
        $this->assertEquals(42, $output->unwrap()->exitCode());
        $process->close();
    }

    // ── Command (high-level API) ────────────────────────────────

    public function testCommandRun(): void
    {
        $result = Command::of('echo')
            ->withArg('world')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isSuccess());
        $this->assertEquals("world\n", $result->unwrap()->stdout()->toString());
    }

    public function testCommandOutput(): void
    {
        $result = Command::of('echo')
            ->withArg('world')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("world\n", $result->unwrap()->toString());
    }

    public function testCommandOutputOnNonZeroExitCode(): void
    {
        $error = Command::of('sh')
            ->withArg('-c')
            ->withArg('echo partial; echo broken >&2; exit 3')
            ->output()
            ->unwrapErr();

        $this->assertInstanceOf(ProcessFailed::class, $error);
        $this->assertSame("broken\n", $error->getMessage());
        $this->assertSame(3, $error->getCode());
        $this->assertSame("partial\n", $error->output()->stdout()->toString());
    }

    public function testCommandOutputWhenTheProgramCannotStart(): void
    {
        $this->assertInstanceOf(ProcessSpawnFailed::class, Command::of('opal-no-such-command')->output()->unwrapErr());
    }

    public function testCommandTimeout(): void
    {
        $result = Command::of('sleep')
            ->withArg('60')
            ->withTimeout(Duration::fromMilliseconds(100))
            ->run();

        $this->assertTrue($result->isErr());
    }

    public function testCommandTimeoutInt(): void
    {
        $result = Command::of('echo')
            ->withArg('fast')
            ->withTimeout(5)
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("fast\n", $result->unwrap()->toString());
    }

    public function testCommandWorkingDirectory(): void
    {
        $result = Command::of('pwd')
            ->withWorkingDirectory('/tmp')
            ->output();

        $this->assertTrue($result->isOk());

        $path = \realpath('/tmp');
        $this->assertEquals($path . "\n", $result->unwrap()->toString());
    }

    public function testCommandEnv(): void
    {
        $result = Command::of('sh')
            ->withArg('-c')
            ->withArg('echo $MY_VAR')
            ->withEnv('MY_VAR', 'hello_env')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("hello_env\n", $result->unwrap()->toString());
    }

    public function testCommandEnvKeepsInheritedVariables(): void
    {
        $result = Command::of('printenv')
            ->withArg('PATH')
            ->withEnv('MY_VAR', 'hello_env')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertSame(\getenv('PATH') . "\n", $result->unwrap()->toString());
    }

    public function testCommandWithStrArg(): void
    {
        $result = Command::of(Str::of('echo'))
            ->withArg(Str::of('typed'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("typed\n", $result->unwrap()->toString());
    }

    public function testCommandFailedExitCode(): void
    {
        $result = Command::of('sh')
            ->withArg('-c')
            ->withArg('exit 1')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
        $this->assertEquals(1, $result->unwrap()->exitCode());
    }

    public function testCommandSpawn(): void
    {
        $result = Command::of('echo')
            ->withArg('spawned')
            ->spawn();

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Process::class, $result->unwrap());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("spawned\n", $output->unwrap()->stdout()->toString());
        $result->unwrap()->close();
    }

    public function testCommandSpawnPipelineReturnsError(): void
    {
        $result = Command::of('echo')
            ->withArg('test')
            ->pipe(Command::of('cat'))
            ->spawn();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PipelineSpawnNotAllowed::class, $result->unwrapErr());
    }

    // ── Pipeline ────────────────────────────────────────────────

    public function testPipelineTwoCommands(): void
    {
        $result = Command::of('echo')
            ->withArg('hello world')
            ->pipe(Command::of('grep')->withArg('world'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("hello world\n", $result->unwrap()->toString());
    }

    public function testPipelineThreeCommands(): void
    {
        $result = Command::of('echo')
            ->withArg('hello world foo')
            ->pipe(Command::of('tr')->withArg(' ')->withArg("\n"))
            ->pipe(Command::of('grep')->withArg('world'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("world\n", $result->unwrap()->toString());
    }

    public function testPipelineNoMatch(): void
    {
        $result = Command::of('echo')
            ->withArg('hello')
            ->pipe(Command::of('grep')->withArg('notfound'))
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
    }

    public function testPipelineHandlesLargeIntermediateStderr(): void
    {
        $script = 'head -c 200000 /dev/urandom | base64 >&2; echo done';

        $result = Command::of('echo')
            ->withArg('start')
            ->pipe(Command::of('sh')->withArg('-c')->withArg($script))
            ->pipe(Command::of('cat'))
            ->withTimeout(Duration::fromSeconds(5))
            ->output();

        $this->assertTrue($result->isOk(), 'pipeline should not deadlock on large intermediate stderr');
        $this->assertEquals("done\n", $result->unwrap()->toString());
    }

    public function testPipelineWithEarlyDownstreamExit(): void
    {
        $result = Command::of('yes')
            ->pipe(Command::of('head')->withArg('-n')->withArg('5'))
            ->withTimeout(Duration::fromSeconds(5))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("y\ny\ny\ny\ny\n", $result->unwrap()->toString());
    }

    // ── Status and Output ───────────────────────────────────────

    public function testStatusSuccess(): void
    {
        $result = Command::of('true')->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isSuccess());
        $this->assertFalse($result->unwrap()->isFailure());
        $this->assertEquals(0, $result->unwrap()->exitCode());
    }

    public function testStatusFailure(): void
    {
        $result = Command::of('false')->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
        $this->assertNotEquals(0, $result->unwrap()->exitCode());
    }

    public function testOutputToString(): void
    {
        $result = Command::of('echo')
            ->withArg('to_string')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertStringContainsString('to_string', $result->unwrap()->toString());
    }

    // ── Command I/O redirection ─────────────────────────────────

    public function testCommandQuiet(): void
    {
        $result = Command::of('echo')
            ->withArg('should be silent')
            ->quiet()
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertEquals('', $result->unwrap()->stdout()->toString());
    }

    public function testCommandToFile(): void
    {
        $tmpFile = \tempnam(\sys_get_temp_dir(), 'opal_test_');

        try {
            $result = Command::of('echo')
                ->withArg('file_output')
                ->toFile($tmpFile)
                ->run();

            $this->assertTrue($result->isOk());
            $this->assertEquals("file_output\n", \file_get_contents($tmpFile));
        } finally {
            @\unlink($tmpFile);
        }
    }

    public function testCommandFromFile(): void
    {
        $tmpFile = \tempnam(\sys_get_temp_dir(), 'opal_test_');
        \file_put_contents($tmpFile, 'from_file_input');

        try {
            $result = Command::of('cat')
                ->fromFile($tmpFile)
                ->output();

            $this->assertTrue($result->isOk());
            $this->assertEquals('from_file_input', $result->unwrap()->toString());
        } finally {
            @\unlink($tmpFile);
        }
    }

    public function testCommandErrorToFile(): void
    {
        $tmpFile = \tempnam(\sys_get_temp_dir(), 'opal_test_');

        try {
            $result = Command::of('sh')
                ->withArg('-c')
                ->withArg('echo err_output >&2')
                ->errorToFile($tmpFile)
                ->run();

            $this->assertTrue($result->isOk());
            $this->assertEquals("err_output\n", \file_get_contents($tmpFile));
        } finally {
            @\unlink($tmpFile);
        }
    }

    public function testCommandBuilder(): void
    {
        $builder = Command::of('echo')
            ->withArg('builder_test')
            ->builder();

        $this->assertInstanceOf(ProcessBuilder::class, $builder);

        $result = $builder->spawn();
        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertEquals("builder_test\n", $output->unwrap()->stdout()->toString());
        $result->unwrap()->close();
    }

    // ── Outside the CLI SAPI ────────────────────────────────────

    public function testPipelineInheritsStderrOutsideCli(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runInPhpCgi(<<<'PHP'
            echo Command::of('sh')
                ->withArg('-c')
                ->withArg('echo piped; echo stage-err >&2')
                ->pipe(Command::of('cat'))
                ->output()
                ->unwrap();
            PHP);

        $this->assertSame(0, $exitCode, $stdout . $stderr);
        $this->assertSame("piped\n", $stdout);
        $this->assertSame("stage-err\n", $stderr);
    }

    /** @return array{int, string, string} */
    private function runInPhpCgi(string $code): array
    {
        $cgi = \dirname(\PHP_BINARY) . '/php-cgi';

        if (!\is_executable($cgi)) {
            $this->markTestSkipped('php-cgi is not installed next to ' . \PHP_BINARY);
        }

        // Not vendor/autoload.php: amphp/byte-stream, a Psalm dependency, defines STDOUT outside the CLI.
        $src = \realpath(__DIR__ . '/../../../src');
        $script = \tempnam(\sys_get_temp_dir(), 'process_test_');
        $this->assertIsString($script);

        \file_put_contents($script, <<<PHP
            <?php
            spl_autoload_register(static function (string \$class): void {
                if (str_starts_with(\$class, 'Opal\\\\')) {
                    require '{$src}/' . str_replace('\\\\', '/', substr(\$class, 5)) . '.php';
                }
            });
            use Opal\\Process\\Command;
            {$code}
            PHP);

        // -q: no CGI headers in the output
        $process = \proc_open([$cgi, '-q', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        $stdout = (string) \stream_get_contents($pipes[1]);
        $stderr = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);
        $exitCode = \proc_close($process);
        @\unlink($script);

        return [$exitCode, $stdout, $stderr];
    }
}
