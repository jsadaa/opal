<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Filesystem\Path;
use Opal\Internal\Signal;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\PipelineSpawnNotAllowed;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\Exception\TimeUnderflow;
use Opal\Type\Str;
use Time\Duration;

/**
 * Runs a program to the end: 30 s timeout by default, pipelines, redirections.
 *
 * @psalm-immutable
 */
final readonly class Command
{
    private ProcessBuilder $builder;
    /** @var Sequence<ProcessBuilder> */
    private Sequence $pipeline;
    private Duration $timeout;

    /** @param Sequence<ProcessBuilder> $pipeline */
    private function __construct(
        ProcessBuilder $builder,
        Sequence $pipeline,
        Duration $timeout,
    ) {
        $this->builder = $builder;
        $this->pipeline = $pipeline;
        $this->timeout = $timeout;
    }

    /**
     * Piped streams, current directory, inherited environment.
     *
     * @psalm-suppress ImpureFunctionCall
     */
    public static function of(string | Str $name): self
    {
        return new self(
            ProcessBuilder::of($name),
            Sequence::new(),
            Duration::fromSeconds(30),
        );
    }

    public function withArg(string | Str $arg): self
    {
        return new self(
            $this->builder->withArg($arg),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function withWorkingDirectory(string | Path $path): self
    {
        return new self(
            $this->builder->withWorkingDirectory($path),
            $this->pipeline,
            $this->timeout,
        );
    }

    /** Added to the inherited environment. */
    public function withEnv(string | Str $var, string | Str $value): self
    {
        return new self(
            $this->builder->withEnv($var, $value),
            $this->pipeline,
            $this->timeout,
        );
    }

    /** An int counts seconds. */
    public function withTimeout(int | Duration $timeout): self
    {
        $duration = match (true) {
            $timeout instanceof Duration => $timeout,
            default => Duration::fromSeconds($timeout),
        };

        return new self(
            $this->builder,
            $this->pipeline,
            $duration,
        );
    }

    public function withStreams(ProcessStreams $streams): self
    {
        return new self(
            $this->builder->withStreams($streams),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function fromFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStdin(StreamDescriptor::file($path, 'r')),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function toFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStdout(StreamDescriptor::file($path, 'w')),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function errorToFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStderr(StreamDescriptor::file($path, 'w')),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function quiet(): self
    {
        return new self(
            $this->builder
                ->withStdout(StreamDescriptor::null())
                ->withStderr(StreamDescriptor::null()),
            $this->pipeline,
            $this->timeout,
        );
    }

    /**
     * Sends the stdout of this command to the stdin of $command. The stderr of every stage
     * but the last goes to the stderr of the PHP process.
     */
    public function pipe(self | ProcessBuilder $command): self
    {
        $builder = $command instanceof self ? $command->builder : $command;

        return new self(
            $this->builder,
            $this->pipeline->add($builder),
            $this->timeout,
        );
    }

    /**
     * Ok whatever the exit code: check Output::isSuccess(). Err only when the program
     * could not run, timed out or could not be read.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow|TimeUnderflow>
     */
    public function run(): Result
    {
        return $this->pipeline->isEmpty()
            ? $this->runSingle()
            : $this->runPipeline();
    }

    /**
     * Starts without waiting. Err(PipelineSpawnNotAllowed) on a pipeline.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|PipelineSpawnNotAllowed>
     */
    public function spawn(): Result
    {
        if (!$this->pipeline->isEmpty()) {
            return Result::err(new PipelineSpawnNotAllowed());
        }

        return $this->builder->spawn();
    }

    /**
     * stdout. On a non-zero exit code, Err holds stderr; when the program did not run, the error message.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Str, Str>
     */
    public function output(): Result
    {
        $result = $this->run();

        if ($result->isErr()) {
            return Result::err(Str::of($result->unwrapErr()->getMessage()));
        }

        $output = $result->unwrap();

        if (!$output->isSuccess()) {
            return Result::err(Str::of($output->stderr()->toString()));
        }

        return Result::ok($output->stdout());
    }

    public function builder(): ProcessBuilder
    {
        return $this->builder;
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow|TimeUnderflow>
     */
    private function runSingle(): Result
    {
        $processResult = $this->builder->spawn();

        if ($processResult->isErr()) {
            return Result::err($processResult->unwrapErr());
        }

        $process = $processResult->unwrap();
        $outputResult = $process->output($this->timeout);
        $process->close();

        if ($outputResult->isErr()) {
            return Result::err($outputResult->unwrapErr());
        }

        return Result::ok($outputResult->unwrap());
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress InvalidPassByReference
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow|TimeUnderflow>
     */
    private function runPipeline(): Result
    {
        /** @var Sequence<ProcessBuilder> $builders */
        $builders = Sequence::of($this->builder)->append($this->pipeline);

        /** @var Sequence<Process> $processes */
        $processes = Sequence::new();

        $i = 0;

        foreach ($builders as $builder) {
            $index = $i++;

            if ($index > 0) {
                $prevProcess = $processes->get($index - 1)->unwrap();
                $stdoutResult = $prevProcess->stdout();

                if ($stdoutResult->isSome()) {
                    $builder = $builder->withStdin(
                        StreamDescriptor::resource($stdoutResult->unwrap()),
                    );
                }
            }

            if ($index < $builders->size() - 1) {
                $currentStreams = $builder->streams();
                $stdoutDesc = $currentStreams->get(FileDescriptor::stdout());

                if ($stdoutDesc->isNone() || $stdoutDesc->unwrap()->isPipe()) {
                    $builder = $builder->withStdout(StreamDescriptor::pipe('w'));
                }

                // Intermediate stderr defaults to a pipe nobody drains: a write past the pipe-buffer size would deadlock the pipeline.
                $stderrDesc = $currentStreams->get(FileDescriptor::stderr());

                if ($stderrDesc->isNone() || $stderrDesc->unwrap()->isPipe()) {
                    $builder = $builder->withStderr(StreamDescriptor::inherit());
                }
            }

            $processResult = $builder->spawn();

            if ($processResult->isErr()) {
                $this->cleanupProcesses($processes);

                return Result::err($processResult->unwrapErr());
            }

            $processes = $processes->add($processResult->unwrap());

            // Drop the parent's read end of the previous pipe so SIGPIPE propagates upstream when a downstream process exits early.
            if ($index > 0) {
                $prevStdout = $processes->get($index - 1)->unwrap()->stdout();

                if ($prevStdout->isSome()) {
                    \fclose($prevStdout->unwrap());
                }
            }
        }

        $lastProcess = $processes->last()->unwrap();

        $firstProcess = $processes->first()->unwrap();
        $stdinResult = $firstProcess->stdin();

        if ($stdinResult->isSome()) {
            $stdinStream = $stdinResult->unwrap();
            \fclose($stdinStream);
        }

        $outputResult = $lastProcess->output($this->timeout);

        $this->cleanupProcesses($processes);

        if ($outputResult->isErr()) {
            return Result::err($outputResult->unwrapErr());
        }

        return Result::ok($outputResult->unwrap());
    }

    /**
     * @psalm-suppress ImpureMethodCall
     *
     * @param Sequence<Process> $processes
     */
    private function cleanupProcesses(Sequence $processes): void
    {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->kill(Signal::KILL);
            }
            $process->close();
        }
    }
}
