<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Filesystem\Path;
use Opal\Option\Option;
use Opal\Type\Str;

/** @psalm-immutable */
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

    /** @psalm-pure */
    public static function pipe(string | Str $mode = 'r'): self
    {
        return new self(
            StreamType::PIPE,
            Option::some($mode instanceof Str ? $mode : Str::from($mode)),
            Option::none(),
        );
    }

    /** @psalm-pure */
    public static function file(string | Path $path, string | Str $mode = 'r'): self
    {
        return new self(
            StreamType::FILE,
            Option::some($mode instanceof Str ? $mode : Str::from($mode)),
            Option::some($path instanceof Path ? $path : Path::from($path)),
        );
    }

    /** @param resource $resource */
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
     * The parent's stream for that descriptor.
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

    /** @psalm-pure */
    public static function null(): self
    {
        return new self(
            StreamType::NULL,
            Option::none(),
            Option::none(),
        );
    }

    /**
     * In the proc_open() format. Null for inherit(): proc_open() leaves an unlisted descriptor to the child,
     * in every SAPI, whereas the STDIN, STDOUT and STDERR constants only exist in the CLI.
     *
     * @return array{string, string}|array{string, string, string}|resource|null
     */
    public function toDescriptor()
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
            StreamType::INHERIT => null,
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
