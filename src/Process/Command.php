<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Filesystem\Path;
use Opal\Internal\Signal;
use Opal\Option\Option;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\PipelineSpawnNotAllowed;
use Opal\Process\Exception\ProcessFailed;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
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
    public static function from(string | Str $name): self
    {
        return new self(
            ProcessBuilder::from($name),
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
            $this
                ->builder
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
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed>
     */
    public function run(): Result
    {
        return match (true) {
            $this->pipeline->isEmpty() => $this->runSingle(),
            default => $this->runPipeline(),
        };
    }

    /**
     * Starts without waiting. A pipeline cannot be spawned: calling this on one is a bug, so it throws.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @throws PipelineSpawnNotAllowed
     * @return Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed>
     */
    public function spawn(): Result
    {
        if (!$this->pipeline->isEmpty()) {
            throw new PipelineSpawnNotAllowed();
        }

        return $this->builder->spawn();
    }

    /**
     * stdout. Err(ProcessFailed) on a non-zero exit code: its message is stderr, its output() the whole Output.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Str, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed|ProcessFailed>
     */
    public function output(): Result
    {
        return $this
            ->run()
            ->flatMap(
                static fn(Output $output): Result => match (true) {
                    $output->isSuccess() => Result::ok($output->stdout()),
                    default => Result::err(new ProcessFailed($output)),
                },
            );
    }

    public function builder(): ProcessBuilder
    {
        return $this->builder;
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed>
     */
    private function runSingle(): Result
    {
        return $this
            ->builder
            ->spawn()
            ->flatMap(function(Process $process): Result {
                $output = $process->output($this->timeout);
                $process->close();

                return $output;
            });
    }

    /**
     * @psalm-suppress ImpureMethodCall
     * @psalm-suppress ImpureFunctionCall
     *
     * @return Result<Output, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed|ProcessTimeout|StreamReadFailed>
     */
    private function runPipeline(): Result
    {
        $stages = Sequence::of($this->builder)->append($this->pipeline);
        $lastIndex = $stages->size() - 1;
        /** @var list<Process> $processes */
        $processes = [];
        /** @var Option<resource> $upstream */
        $upstream = Option::none();

        foreach ($stages as $index => $builder) {
            $spawned = self::connect($builder, $upstream, $index < $lastIndex)->spawn();

            // Drop the parent's read end of the previous pipe so SIGPIPE propagates upstream when a downstream process exits early.
            $upstream->inspect(static fn($stream) => \fclose($stream));

            if ($spawned->isErr()) {
                self::cleanupProcesses($processes);

                return Result::err($spawned->unwrapErr());
            }

            $processes[] = $spawned->unwrap();
            $upstream = $spawned->unwrap()->stdout();
        }

        $processes[0]->stdin()->inspect(static fn($stream) => \fclose($stream));
        $output = $processes[$lastIndex]->output($this->timeout);
        self::cleanupProcesses($processes);

        return $output;
    }

    /**
     * Reads the previous stage's stdout and, unless redirected, writes to a pipe for the next stage.
     *
     * @param Option<resource> $upstream
     */
    private static function connect(ProcessBuilder $builder, Option $upstream, bool $hasNext): ProcessBuilder
    {
        $builder = $upstream->mapOr(
            static fn($stdout): ProcessBuilder => $builder->withStdin(StreamDescriptor::resource($stdout)),
            $builder,
        );

        if (!$hasNext) {
            return $builder;
        }

        $streams = $builder->streams();
        $isPipe = static fn(StreamDescriptor $descriptor): bool => $descriptor->isPipe();

        if ($streams->get(FileDescriptor::stdout())->isNoneOr($isPipe)) {
            $builder = $builder->withStdout(StreamDescriptor::pipe('w'));
        }

        // Intermediate stderr defaults to a pipe nobody drains: a write past the pipe-buffer size would deadlock the pipeline.
        if ($streams->get(FileDescriptor::stderr())->isNoneOr($isPipe)) {
            $builder = $builder->withStderr(StreamDescriptor::inherit());
        }

        return $builder;
    }

    /**
     * @psalm-suppress ImpureMethodCall
     *
     * @param list<Process> $processes
     */
    private static function cleanupProcesses(array $processes): void
    {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->kill(Signal::KILL);
            }
            $process->close();
        }
    }
}
