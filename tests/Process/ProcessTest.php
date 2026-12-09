<?php

declare(strict_types = 1);

namespace Opal\Tests\Process;

use Opal\Process\Command;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\PipelineSpawnNotAllowed;
use Opal\Process\Exception\ProcessFailed;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Process\Process;
use Opal\Process\ProcessBuilder;
use Opal\Process\StreamDescriptor;
use Opal\Tests\RunsPhpTrait;
use Opal\Time\Instant;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;
use Time\Duration;

class ProcessTest extends TestCase
{
    use RunsPhpTrait;

    public function testProcessBuilderSpawn(): void
    {
        $process = ProcessBuilder::from('echo')
            ->withArg('hello')
            ->spawn();

        $this->assertTrue($process->isOk());
        $this->assertInstanceOf(Process::class, $process->unwrap());

        $output = $process->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals("hello\n", $stdout->toString());
    }

    public function testProcessBuilderEmptyCommandReturnsError(): void
    {
        $result = ProcessBuilder::from('')->spawn();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidCommand::class, $result->unwrapErr());
    }

    public function testProcessBuilderInvalidWorkingDirectoryReturnsError(): void
    {
        $result = ProcessBuilder::from('echo')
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
            $result = ProcessBuilder::from('opal-command-that-does-not-exist')->spawn();
        } finally {
            \restore_error_handler();
        }

        $this->assertInstanceOf(ProcessSpawnFailed::class, $result->unwrapErr());
        $this->assertSame([], $warnings);
    }

    public function testProcessBuilderWithMultipleArgs(): void
    {
        $result = ProcessBuilder::from('echo')
            ->withArgs(['-n', 'hello world'])
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals('hello world', $stdout->toString());
    }

    public function testProcessBuilderWithWorkingDirectory(): void
    {
        $result = ProcessBuilder::from('pwd')
            ->withWorkingDirectory('/tmp')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());

        $path = \realpath('/tmp');
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals($path . "\n", $stdout->toString());
    }

    public function testProcessBuilderWithEnvironmentVariable(): void
    {
        $result = ProcessBuilder::from('sh')
            ->withArgs(['-c', 'echo $MY_TEST_VAR'])
            ->withEnv('MY_TEST_VAR', 'test_value')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals("test_value\n", $stdout->toString());
    }

    public function testProcessBuilderClearEnv(): void
    {
        $result = ProcessBuilder::from('env')
            ->clearEnv()
            ->withEnv('ONLY_THIS', 'var')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals("ONLY_THIS=var\n", $stdout->toString());
    }

    public function testProcessBuilderInheritEnvFalse(): void
    {
        $result = ProcessBuilder::from('env')
            ->withoutInheritEnv()
            ->withEnv('A', '1')
            ->withEnv('B', '2')
            ->spawn();

        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());

        $stdout = $output->unwrap()->stdout();
        $lines = \explode("\n", \trim($stdout->toString()));
        \sort($lines);
        $this->assertEquals(['A=1', 'B=2'], $lines);
    }

    public function testProcessBuilderWithoutInheritEnvPassesAnEmptyEnvironment(): void
    {
        $output = ProcessBuilder::from('env')
            ->withoutInheritEnv()
            ->spawn()
            ->unwrap()
            ->output(Duration::fromSeconds(5))
            ->unwrap();

        $this->assertSame('', $output->stdout()->toString());
    }

    public function testProcessBuilderInheritsTheEnvironmentByDefault(): void
    {
        $output = ProcessBuilder::from('printenv')
            ->withArg('PATH')
            ->spawn()
            ->unwrap()
            ->output(Duration::fromSeconds(5))
            ->unwrap();

        $this->assertSame(\getenv('PATH') . "\n", $output->stdout()->toString());
    }

    public function testProcessBuilderEnvOverridesAnInheritedVariable(): void
    {
        \putenv('OPAL_TEST_VAR=inherited');

        try {
            $output = ProcessBuilder::from('printenv')
                ->withArg('OPAL_TEST_VAR')
                ->withEnv('OPAL_TEST_VAR', 'custom')
                ->spawn()
                ->unwrap()
                ->output(Duration::fromSeconds(5))
                ->unwrap();
        } finally {
            \putenv('OPAL_TEST_VAR');
        }

        $this->assertSame("custom\n", $output->stdout()->toString());
    }

    public function testProcessStatus(): void
    {
        $process = ProcessBuilder::from('sleep')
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
        $process = ProcessBuilder::from('echo')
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
        $process = ProcessBuilder::from('echo')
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
        $process = ProcessBuilder::from('sleep')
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
        $process = ProcessBuilder::from('sleep')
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
        $process = ProcessBuilder::from('sleep')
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
        $process = ProcessBuilder::from('echo')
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
        $process = ProcessBuilder::from('sh')
            ->withArgs(['-c', 'echo error >&2'])
            ->spawn()
            ->unwrap();

        \usleep(100000); // 100ms

        $result = $process->readStderr();
        $this->assertTrue($result->isOk());
        $this->assertEquals("error\n", $result->unwrap()->toString());
        $process->close();
    }

    public function testReadStdoutAndStderrWithoutPipe(): void
    {
        $process = ProcessBuilder::from('true')
            ->withStdout(StreamDescriptor::null())
            ->withStderr(StreamDescriptor::null())
            ->spawn()
            ->unwrap();

        $this->assertInstanceOf(StreamReadFailed::class, $process->readStdout()->unwrapErr());
        $this->assertInstanceOf(StreamReadFailed::class, $process->readStderr()->unwrapErr());

        $process->close();
    }

    public function testProcessOutput(): void
    {
        $process = ProcessBuilder::from('echo')
            ->withArg('output test')
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertTrue($output->unwrap()->isSuccess());

        $stdout = $output->unwrap()->stdout();
        $stderr = $output->unwrap()->stderr();

        $this->assertEquals("output test\n", $stdout->toString());
        $this->assertEquals('', $stderr->toString());
        $process->close();
    }

    public function testProcessOutputTimeout(): void
    {
        $process = ProcessBuilder::from('sleep')
            ->withArg('60')
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromMilliseconds(100));
        $this->assertTrue($output->isErr());
        $this->assertInstanceOf(ProcessTimeout::class, $output->unwrapErr());
        $this->assertTrue($process->wait(Duration::fromSeconds(1))->isOk());
        $process->close();
    }

    public function testProcessOutputTimeoutWithRedirectedStreams(): void
    {
        $process = ProcessBuilder::from('sleep')
            ->withArg('60')
            ->withStdout(StreamDescriptor::null())
            ->withStderr(StreamDescriptor::null())
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromMilliseconds(100));
        $this->assertInstanceOf(ProcessTimeout::class, $output->unwrapErr());
        $this->assertTrue($process->wait(Duration::fromSeconds(1))->isOk());
        $process->close();
    }

    public function testProcessOutputWithStderr(): void
    {
        $process = ProcessBuilder::from('sh')
            ->withArgs(['-c', 'echo out && echo err >&2'])
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());

        $stdout = $output->unwrap()->stdout();
        $stderr = $output->unwrap()->stderr();

        $this->assertEquals("out\n", $stdout->toString());
        $this->assertEquals("err\n", $stderr->toString());
        $process->close();
    }

    public function testProcessOutputReadsBeyondOneChunk(): void
    {
        $process = ProcessBuilder::from('head')
            ->withArgs(['-c', '100000', '/dev/zero'])
            ->spawn()
            ->unwrap();

        $stdout = $process
            ->output(Duration::fromSeconds(5))
            ->unwrap()
            ->stdout();
        $process->close();

        $this->assertSame(100000, $stdout->byteSize());
    }

    public function testProcessOutputReportsAFailedRead(): void
    {
        \stream_wrapper_register('opal-failing-read', FailingReadStream::class);

        try {
            $handle = \proc_open(
                ['sleep', '60'],
                [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            $process = Process::fromHandle($handle, [
                1 => \fopen('opal-failing-read://', 'r'),
                2 => $pipes[2],
            ]);
            $result = $process->output(Duration::fromSeconds(1));
            $process->close();
        } finally {
            \stream_wrapper_unregister('opal-failing-read');
        }

        $this->assertInstanceOf(StreamReadFailed::class, $result->unwrapErr());
    }

    public function testStdinWriterWithoutStdinPipe(): void
    {
        $process = ProcessBuilder::from('true')
            ->withStdin(StreamDescriptor::null())
            ->spawn()
            ->unwrap();

        $this->assertInstanceOf(StreamWriteFailed::class, $process->stdinWriter()->unwrapErr());
        $this->assertInstanceOf(StreamWriteFailed::class, $process->writeStdin('ignored')->unwrapErr());

        $process->close();
    }

    public function testProcessWriteStdin(): void
    {
        $process = ProcessBuilder::from('cat')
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

        $process->wait(Duration::fromSeconds(5));
        $output = $process->readStdout();
        $this->assertTrue($output->isOk());
        $this->assertEquals('hello from stdin', $output->unwrap()->toString());
        $process->close();
    }

    public function testProcessExitCode(): void
    {
        $process = ProcessBuilder::from('sh')
            ->withArgs(['-c', 'exit 42'])
            ->spawn()
            ->unwrap();

        $output = $process->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $this->assertTrue($output->unwrap()->isFailure());
        $this->assertEquals(42, $output->unwrap()->exitCode());
        $process->close();
    }

    public function testCommandRun(): void
    {
        $result = Command::from('echo')
            ->withArg('world')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isSuccess());
        $stdout = $result->unwrap()->stdout();
        $this->assertEquals("world\n", $stdout->toString());
    }

    public function testCommandOutput(): void
    {
        $result = Command::from('echo')
            ->withArg('world')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("world\n", $result->unwrap()->toString());
    }

    public function testCommandOutputOnNonZeroExitCode(): void
    {
        $error = Command::from('sh')
            ->withArg('-c')
            ->withArg('echo partial; echo broken >&2; exit 3')
            ->output()
            ->unwrapErr();

        $this->assertInstanceOf(ProcessFailed::class, $error);
        $this->assertSame("broken\n", $error->getMessage());
        $this->assertSame(3, $error->getCode());

        $stdout = $error->output()->stdout();
        $this->assertSame("partial\n", $stdout->toString());
    }

    public function testCommandOutputWhenTheProgramCannotStart(): void
    {
        $result = Command::from('opal-no-such-command')->output();

        $this->assertInstanceOf(ProcessSpawnFailed::class, $result->unwrapErr());
    }

    public function testCommandTimeout(): void
    {
        $result = Command::from('sleep')
            ->withArg('60')
            ->withTimeout(Duration::fromMilliseconds(100))
            ->run();

        $this->assertTrue($result->isErr());
    }

    public function testCommandTimeoutInt(): void
    {
        $result = Command::from('echo')
            ->withArg('fast')
            ->withTimeout(5)
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("fast\n", $result->unwrap()->toString());
    }

    public function testCommandWorkingDirectory(): void
    {
        $result = Command::from('pwd')
            ->withWorkingDirectory('/tmp')
            ->output();

        $this->assertTrue($result->isOk());

        $path = \realpath('/tmp');
        $this->assertEquals($path . "\n", $result->unwrap()->toString());
    }

    public function testCommandEnv(): void
    {
        $result = Command::from('sh')
            ->withArg('-c')
            ->withArg('echo $MY_VAR')
            ->withEnv('MY_VAR', 'hello_env')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("hello_env\n", $result->unwrap()->toString());
    }

    public function testCommandEnvKeepsInheritedVariables(): void
    {
        $result = Command::from('printenv')
            ->withArg('PATH')
            ->withEnv('MY_VAR', 'hello_env')
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertSame(\getenv('PATH') . "\n", $result->unwrap()->toString());
    }

    public function testCommandWithStrArg(): void
    {
        $result = Command::from(Str::from('echo'))
            ->withArg(Str::from('typed'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("typed\n", $result->unwrap()->toString());
    }

    public function testCommandFailedExitCode(): void
    {
        $result = Command::from('sh')
            ->withArg('-c')
            ->withArg('exit 1')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
        $this->assertEquals(1, $result->unwrap()->exitCode());
    }

    public function testCommandSpawn(): void
    {
        $result = Command::from('echo')
            ->withArg('spawned')
            ->spawn();

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Process::class, $result->unwrap());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals("spawned\n", $stdout->toString());
        $result->unwrap()->close();
    }

    public function testCommandSpawnPipelineThrows(): void
    {
        $this->expectException(PipelineSpawnNotAllowed::class);

        Command::from('echo')
            ->withArg('test')
            ->pipe(Command::from('cat'))
            ->spawn();
    }

    public function testPipelineTwoCommands(): void
    {
        $result = Command::from('echo')
            ->withArg('hello world')
            ->pipe(Command::from('grep')->withArg('world'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("hello world\n", $result->unwrap()->toString());
    }

    public function testPipelineThreeCommands(): void
    {
        $wordsPerLine = Command::from('tr')
            ->withArg(' ')
            ->withArg("\n");

        $result = Command::from('echo')
            ->withArg('hello world foo')
            ->pipe($wordsPerLine)
            ->pipe(Command::from('grep')->withArg('world'))
            ->output();

        $this->assertTrue($result->isOk());
        $this->assertEquals("world\n", $result->unwrap()->toString());
    }

    public function testPipelineNoMatch(): void
    {
        $result = Command::from('echo')
            ->withArg('hello')
            ->pipe(Command::from('grep')->withArg('notfound'))
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
    }

    public function testPipelineStageThatCannotStart(): void
    {
        $start = Instant::now();

        $result = Command::from('sleep')
            ->withArg('60')
            ->pipe(Command::from('opal-no-such-command'))
            ->run();

        $this->assertInstanceOf(ProcessSpawnFailed::class, $result->unwrapErr());
        // close() waits for the program to end: returning this fast means the first stage was killed.
        $this->assertTrue($start->elapsed() < Duration::fromSeconds(5));
    }

    public function testPipelineKeepsIntermediateStderrRedirection(): void
    {
        $tmpFile = \tempnam(\sys_get_temp_dir(), 'opal_test_');

        try {
            $result = Command::from('sh')
                ->withArg('-c')
                ->withArg('echo out; echo err >&2')
                ->errorToFile($tmpFile)
                ->pipe(Command::from('cat'))
                ->output();

            $this->assertSame("out\n", $result->unwrap()->toString());
            $this->assertSame("err\n", \file_get_contents($tmpFile));
        } finally {
            @\unlink($tmpFile);
        }
    }

    // An intermediate stage writes its stderr to the stderr of the PHP process: run these pipelines in their
    // own process, so that this output does not land in PHPUnit's.

    public function testPipelineHandlesLargeIntermediateStderr(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runPhp(<<<'PHP'
            use Opal\Process\Command;
            use Time\Duration;

            $noisyStage = Command::from('sh')
                ->withArg('-c')
                ->withArg('head -c 200000 /dev/urandom | base64 >&2; echo done');

            echo Command::from('echo')
                ->withArg('start')
                ->pipe($noisyStage)
                ->pipe(Command::from('cat'))
                ->withTimeout(Duration::fromSeconds(5))
                ->output()
                ->unwrap();
            PHP);

        $this->assertSame(0, $exitCode, 'pipeline should not deadlock on large intermediate stderr');
        $this->assertSame("done\n", $stdout);
        $this->assertGreaterThan(200_000, \strlen($stderr));
    }

    public function testPipelineWithEarlyDownstreamExit(): void
    {
        [$exitCode, $stdout] = $this->runPhp(<<<'PHP'
            use Opal\Process\Command;
            use Time\Duration;

            $firstFiveLines = Command::from('head')
                ->withArg('-n')
                ->withArg('5');

            echo Command::from('yes')
                ->pipe($firstFiveLines)
                ->withTimeout(Duration::fromSeconds(5))
                ->output()
                ->unwrap();
            PHP);

        $this->assertSame(0, $exitCode);
        $this->assertSame("y\ny\ny\ny\ny\n", $stdout);
    }

    public function testStatusSuccess(): void
    {
        $result = Command::from('true')->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isSuccess());
        $this->assertFalse($result->unwrap()->isFailure());
        $this->assertEquals(0, $result->unwrap()->exitCode());
    }

    public function testStatusFailure(): void
    {
        $result = Command::from('false')->run();

        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isFailure());
        $this->assertNotEquals(0, $result->unwrap()->exitCode());
    }

    public function testOutputToString(): void
    {
        $result = Command::from('echo')
            ->withArg('to_string')
            ->run();

        $this->assertTrue($result->isOk());
        $this->assertStringContainsString('to_string', $result->unwrap()->toString());
    }

    public function testCommandQuiet(): void
    {
        $result = Command::from('echo')
            ->withArg('should be silent')
            ->quiet()
            ->run();

        $this->assertTrue($result->isOk());
        $stdout = $result->unwrap()->stdout();
        $this->assertEquals('', $stdout->toString());
    }

    public function testCommandToFile(): void
    {
        $tmpFile = \tempnam(\sys_get_temp_dir(), 'opal_test_');

        try {
            $result = Command::from('echo')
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
            $result = Command::from('cat')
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
            $result = Command::from('sh')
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
        $builder = Command::from('echo')
            ->withArg('builder_test')
            ->builder();

        $this->assertInstanceOf(ProcessBuilder::class, $builder);

        $result = $builder->spawn();
        $this->assertTrue($result->isOk());

        $output = $result->unwrap()->output(Duration::fromSeconds(5));
        $this->assertTrue($output->isOk());
        $stdout = $output->unwrap()->stdout();
        $this->assertEquals("builder_test\n", $stdout->toString());
        $result->unwrap()->close();
    }

    public function testPipelineInheritsStderrOutsideCli(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runPhp(<<<'PHP'
            use Opal\Process\Command;

            echo Command::from('sh')
                ->withArg('-c')
                ->withArg('echo piped; echo stage-err >&2')
                ->pipe(Command::from('cat'))
                ->output()
                ->unwrap();
            PHP, $this->phpCgi());

        $this->assertSame(0, $exitCode, $stdout . $stderr);
        $this->assertSame("piped\n", $stdout);
        $this->assertSame("stage-err\n", $stderr);
    }
}
