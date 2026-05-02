<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Filesystem\Path;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\PipelineSpawnNotAllowed;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Duration;
use Opal\Time\Exception\TimeOverflow;
use Opal\Type\Str;

/**
 * High-level command execution with pipeline support.
 * Acts as a convenient wrapper around ProcessBuilder.
 *
 * @psalm-immutable
 */
final readonly class Command
{
    private ProcessBuilder $builder;
    /** @var Sequence<ProcessBuilder> */
    private Sequence $pipeline;
    private Duration $timeout;

    /**
     * @param Sequence<ProcessBuilder> $pipeline
     */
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
     * Creates a new command.
     *
     * @psalm-suppress ImpureFunctionCall
     */
    public static function of(string | Str $name): self
    {
        return new self(
            ProcessBuilder::of($name),
            Sequence::new(),
            Duration::ofSeconds(30),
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

    public function withEnv(string | Str $var, string | Str $value): self
    {
        return new self(
            $this->builder->withEnv($var, $value),
            $this->pipeline,
            $this->timeout,
        );
    }

    public function withTimeout(int | Duration $timeout): self
    {
        $duration = match (true) {
            $timeout instanceof Duration => $timeout,
            default => Duration::ofSeconds($timeout),
        };

        return new self(
            $this->builder,
            $this->pipeline,
            $duration,
        );
    }

    /**
     * Configures input/output streams.
     */
    public function withStreams(ProcessStreams $streams): self
    {
        return new self(
            $this->builder->withStreams($streams),
            $this->pipeline,
            $this->timeout,
        );
    }

    /**
     * Redirects stdin from a file.
     */
    public function fromFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStdin(StreamDescriptor::file($path, 'r')),
            $this->pipeline,
            $this->timeout,
        );
    }

    /**
     * Redirects stdout to a file.
     */
    public function toFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStdout(StreamDescriptor::file($path, 'w')),
            $this->pipeline,
            $this->timeout,
        );
    }

    /**
     * Redirects stderr to a file.
     */
    public function errorToFile(string | Path $path): self
    {
        return new self(
            $this->builder->withStderr(StreamDescriptor::file($path, 'w')),
            $this->pipeline,
            $this->timeout,
        );
    }

    /**
     * Suppresses all output (redirects to null).
     */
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
     * Pipe this command into another command.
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
     * Executes the command and returns the output.
     *
     * Always returns Ok(Output) on successful process execution, regardless of exit code.
     * Check Output::isSuccess() to determine if the command exited successfully.
     * Returns Err only for process spawn/IO failures, not for non-zero exit codes.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow>
     */
    public function run(): Result
    {
        return $this->pipeline->isEmpty()
            ? $this->runSingle()
            : $this->runPipeline();
    }

    /**
     * Spawns the command without waiting for it to complete.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|PipelineSpawnNotAllowed>
     */
    public function spawn(): Result
    {
        if (!$this->pipeline->isEmpty()) {
            /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|PipelineSpawnNotAllowed> */
            return Result::err(new PipelineSpawnNotAllowed());
        }

        /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|PipelineSpawnNotAllowed> */
        return $this->builder->spawn();
    }

    /**
     * Executes the command and returns only stdout as a string.
     *
     * Returns Err(Str) with the stderr content if the exit code is non-zero,
     * or with the error message if the process could not be spawned.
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
            /** @var Result<Str, Str> */
            return Result::err(Str::of($result->unwrapErr()->getMessage()));
        }

        $output = $result->unwrap();

        if (!$output->isSuccess()) {
            /** @var Result<Str, Str> */
            return Result::err(Str::of($output->stderr()->toString()));
        }

        /** @var Result<Str, Str> */
        return Result::ok($output->stdout());
    }

    /**
     * Gets the underlying ProcessBuilder for advanced configuration.
     */
    public function builder(): ProcessBuilder
    {
        return $this->builder;
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow>
     */
    private function runSingle(): Result
    {
        $processResult = $this->builder->spawn();

        if ($processResult->isErr()) {
            /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
            return Result::err($processResult->unwrapErr());
        }

        $process = $processResult->unwrap();
        $outputResult = $process->output($this->timeout);
        $process->close();

        if ($outputResult->isErr()) {
            /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
            return Result::err($outputResult->unwrapErr());
        }

        /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
        return Result::ok($outputResult->unwrap());
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress InvalidPassByReference
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow>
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

                /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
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
            /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
            return Result::err($outputResult->unwrapErr());
        }

        /** @var Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|TimeOverflow> */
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
                $process->kill(\SIGKILL);
            }
            $process->close();
        }
    }
}
