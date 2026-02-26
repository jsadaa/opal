<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Filesystem\Path;
use Opal\Option\Option;
use Opal\Type\Str;

/**
 * Describes how a file descriptor should be set up for a process.
 *
 * @psalm-immutable
 */
final class StreamDescriptor
{
    private readonly StreamType $type;
    /** @var Option<Str> */
    private readonly Option $mode;
    /** @var Option<Path> */
    private readonly Option $path;
    /** @var ?resource */
    private $resource;

    /**
     * @param Option<Str> $mode
     * @param Option<Path> $path
     * @param ?resource $resource
     */
    private function __construct(
        StreamType $type,
        Option $mode,
        Option $path,
        $resource = null,
    ) {
        $this->type = $type;
        $this->mode = $mode;
        $this->path = $path;
        $this->resource = $resource;
    }

    /**
     * Creates a pipe descriptor for inter-process communication.
     *
     * @psalm-pure
     */
    public static function pipe(string | Str $mode = 'r'): self
    {
        return new self(
            StreamType::PIPE,
            \is_string($mode) ? Option::some(Str::of($mode)) : Option::some($mode),
            Option::none(),
        );
    }

    /**
     * Creates a file descriptor that reads from or writes to a file.
     *
     * @psalm-pure
     */
    public static function file(string | Path $path, string | Str $mode = 'r'): self
    {
        return new self(
            StreamType::FILE,
            \is_string($mode) ? Option::some(Str::of($mode)) : Option::some($mode),
            \is_string($path) ? Option::some(Path::of($path)) : Option::some($path),
        );
    }

    /**
     * Creates a descriptor from an existing resource.
     *
     * @param resource $resource
     */
    public static function resource($resource): self
    {
        return new self(
            StreamType::RESOURCE,
            Option::none(),
            Option::none(),
            $resource,
        );
    }

    /**
     * Inherits the file descriptor from the parent process.
     *
     * @psalm-pure
     */
    public static function inherit(): self
    {
        return new self(
            StreamType::INHERIT,
            Option::none(),
            Option::none(),
        );
    }

    /**
     * Redirects to /dev/null (or equivalent).
     *
     * @psalm-pure
     */
    public static function null(): self
    {
        return new self(
            StreamType::NULL,
            Option::none(),
            Option::none(),
        );
    }

    /**
     * Converts to PHP's proc_open descriptor format.
     *
     * @param int $fd File descriptor number (0=stdin, 1=stdout, 2=stderr).
     *                Used by INHERIT to resolve the correct parent resource.
     *
     * @return array{string, string}|array{string, string, string}|resource|null
     */
    public function toDescriptor(int $fd = 0)
    {
        return match ($this->type) {
            StreamType::PIPE => ['pipe', $this->mode->isSome() ? $this->mode->unwrap()->toString() : 'r'],
            StreamType::FILE => [
                'file',
                $this->path->isSome()
                ? $this->path->unwrap()->toString()
                : '',
                $this->mode->isSome()
                ? $this->mode->unwrap()->toString()
                : 'r',
            ],
            StreamType::RESOURCE => $this->resource,
            StreamType::INHERIT => match ($fd) {
                1 => \STDOUT,
                2 => \STDERR,
                default => \STDIN,
            },
            StreamType::NULL => ['file', '/dev/null', 'r+'],
        };
    }

    public function isPipe(): bool
    {
        return $this->type === StreamType::PIPE;
    }

    public function isFile(): bool
    {
        return $this->type === StreamType::FILE;
    }

    public function isResource(): bool
    {
        return $this->type === StreamType::RESOURCE;
    }

    public function isInherit(): bool
    {
        return $this->type === StreamType::INHERIT;
    }

    public function isNull(): bool
    {
        return $this->type === StreamType::NULL;
    }
}
