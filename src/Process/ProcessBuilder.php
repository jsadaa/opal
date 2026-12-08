<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Map;
use Opal\Collection\Sequence;
use Opal\Filesystem\Path;
use Opal\Internal\Platform;
use Opal\Process\Exception\InvalidCommand;
use Opal\Process\Exception\InvalidWorkingDirectory;
use Opal\Process\Exception\ProcessSpawnFailed;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * Immutable builder for creating processes.
 *
 * @psalm-immutable
 */
final readonly class ProcessBuilder
{
    private Str $command;
    /** @var Sequence<Str> */
    private Sequence $args;
    private Path $workingDirectory;
    /** @var Map<Str, Str> */
    private Map $environment;
    private ProcessStreams $streams;
    private bool $inheritEnv;

    /**
     * @param Sequence<Str> $args
     * @param Map<Str, Str> $environment
     */
    private function __construct(
        Str $command,
        Sequence $args,
        Path $workingDirectory,
        Map $environment,
        ProcessStreams $streams,
        bool $inheritEnv,
    ) {
        $this->command = $command;
        $this->args = $args;
        $this->workingDirectory = $workingDirectory;
        $this->environment = $environment;
        $this->streams = $streams;
        $this->inheritEnv = $inheritEnv;
    }

    /**
     * @psalm-suppress ImpureFunctionCall
     */
    public static function of(string | Str $command): self
    {
        Platform::ensureUnix();

        return new self(
            $command instanceof Str ? $command : Str::of($command),
            Sequence::new(),
            Path::of(\getcwd() ?: '/'),
            Map::new(),
            ProcessStreams::defaults(),
            true,
        );
    }

    public function withArg(string | Str $arg): self
    {
        return new self(
            $this->command,
            $this->args->add($arg instanceof Str ? $arg : Str::of($arg)),
            $this->workingDirectory,
            $this->environment,
            $this->streams,
            $this->inheritEnv,
        );
    }

    /**
     * @param array<string>|Sequence<Str> $args
     */
    public function withArgs($args): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        $sequence = $args instanceof Sequence
            ? $args
            : Sequence::of(...\array_map(static fn($a) => Str::of($a), $args));

        return new self(
            $this->command,
            $this->args->append($sequence),
            $this->workingDirectory,
            $this->environment,
            $this->streams,
            $this->inheritEnv,
        );
    }

    public function withWorkingDirectory(string | Path $path): self
    {
        return new self(
            $this->command,
            $this->args,
            $path instanceof Path ? $path : Path::of($path),
            $this->environment,
            $this->streams,
            $this->inheritEnv,
        );
    }

    public function withEnv(string | Str $key, string | Str $value): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment->add(
                $key instanceof Str ? $key : Str::of($key),
                $value instanceof Str ? $value : Str::of($value),
            ),
            $this->streams,
            $this->inheritEnv,
        );
    }

    public function withInheritEnv(): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $this->streams,
            true,
        );
    }

    public function withoutInheritEnv(): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $this->streams,
            false,
        );
    }

    public function clearEnv(): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            Map::new(),
            $this->streams,
            false,
        );
    }

    public function withStdin(StreamDescriptor $descriptor): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $this->streams->withStdin($descriptor),
            $this->inheritEnv,
        );
    }

    public function withStdout(StreamDescriptor $descriptor): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $this->streams->withStdout($descriptor),
            $this->inheritEnv,
        );
    }

    public function withStderr(StreamDescriptor $descriptor): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $this->streams->withStderr($descriptor),
            $this->inheritEnv,
        );
    }

    public function withStreams(ProcessStreams $streams): self
    {
        return new self(
            $this->command,
            $this->args,
            $this->workingDirectory,
            $this->environment,
            $streams,
            $this->inheritEnv,
        );
    }

    public function streams(): ProcessStreams
    {
        return $this->streams;
    }

    /**
     * Spawns the process.
     *
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     *
     * @return Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed>
     */
    public function spawn(): Result
    {
        if ($this->command->isEmpty()) {
            /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed> */
            return Result::err(new InvalidCommand());
        }

        if (!$this->workingDirectory->isDir()) {
            /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed> */
            return Result::err(new InvalidWorkingDirectory($this->workingDirectory->toString()));
        }

        $commandArray = $this->buildCommandArray();
        $descriptorSpec = $this->streams->toDescriptorArray();
        /** @var array<int, resource> $pipes */
        $pipes = [];

        $handle = \proc_open(
            $commandArray,
            $descriptorSpec,
            $pipes,
            $this->workingDirectory->toString(),
            $this->buildEnvironmentArray(),
            ['suppress_errors' => true, 'bypass_shell' => true],
        );

        if (!\is_resource($handle)) {
            /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed> */
            return Result::err(new ProcessSpawnFailed());
        }

        /** @var array<int, resource> $typedPipes */
        $typedPipes = $pipes;

        /** @var Result<Process, InvalidCommand|InvalidWorkingDirectory|ProcessSpawnFailed> */
        return Result::ok(Process::ofHandle($handle, $typedPipes));
    }

    /**
     * Builds the command as an array for proc_open (bypass_shell mode).
     *
     * @return array<int, string>
     */
    private function buildCommandArray(): array
    {
        /** @psalm-suppress ImpureFunctionCall */
        $args = $this->args->fold(
            /**
             * @param array<int, string> $carry
             * @return array<int, string>
             */
            static fn(array $carry, Str $arg): array => [...$carry, $arg->toString()],
            [],
        );

        return [$this->command->toString(), ...$args];
    }

    /**
     * @return array<string, string>|null
     */
    private function buildEnvironmentArray(): ?array
    {
        if (!$this->inheritEnv && $this->environment->isEmpty()) {
            return [];
        }

        if ($this->inheritEnv && $this->environment->isEmpty()) {
            return null;
        }

        /** @psalm-suppress ImpureFunctionCall */
        $custom = $this->environment->fold(
            /**
             * @param array<string, string> $env
             * @return array<string, string>
             */
            static fn(array $env, Str $key, Str $value): array => \array_merge(
                $env,
                [$key->toString() => $value->toString()],
            ),
            [],
        );

        if (!$this->inheritEnv) {
            return $custom;
        }

        // $_ENV is empty unless variables_order contains "E", which the default php.ini does not.
        /** @psalm-suppress ImpureFunctionCall */
        return \array_merge(\getenv(), $custom);
    }
}
