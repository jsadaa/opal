<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Collection\Sequence;
use Opal\Filesystem\Exception\InvalidPath;
use Opal\Filesystem\Exception\PrefixNotFound;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * Immutable Unix path.
 *
 * @psalm-immutable
 */
final readonly class Path
{
    private string $path;

    private function __construct(string $path)
    {
        $this->path = $path;
    }

    public function __toString(): string
    {
        return $this->path;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Path' => $this->path];
    }

    /** @psalm-pure */
    public static function from(string | Str | self $path): self
    {
        if ($path instanceof self) {
            return $path;
        }

        return new self($path instanceof Str ? $path->toString() : $path);
    }

    public function exists(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \file_exists($this->path);
    }

    /** Follows symlinks. */
    public function isFile(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \is_file($this->path);
    }

    /** Follows symlinks. */
    public function isDir(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \is_dir($this->path);
    }

    public function isSymLink(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \is_link($this->path);
    }

    /** Starts with /. */
    public function isAbsolute(): bool
    {
        return \str_starts_with($this->path, '/');
    }

    public function isRelative(): bool
    {
        return !$this->isAbsolute();
    }

    /**
     * Resolves symlinks, . and .. with realpath(): the path must exist.
     *
     * @return Result<Path, InvalidPath>
     */
    public function canonicalize(): Result
    {
        /** @psalm-suppress ImpureFunctionCall */
        $canonicalPath = \realpath($this->path);

        return match (true) {
            $canonicalPath === false => Result::err(new InvalidPath(\sprintf("Failed to canonicalize path '%s'", $this->path))),
            default => Result::ok(new self($canonicalPath)),
        };
    }

    public function toString(): string
    {
        return $this->path;
    }

    public function toStr(): Str
    {
        return Str::from($this->path);
    }

    /**
     * None for / and for a bare name such as file.txt.
     *
     * @return Option<Path>
     */
    public function parent(): Option
    {
        $parentPath = \dirname($this->path);

        return match (true) {
            $parentPath === '.' || $parentPath === $this->path => Option::none(),
            default => Option::some(new self($parentPath)),
        };
    }

    /**
     * From the parent up to /. Empty for / and for a bare name such as file.txt.
     *
     * @return Sequence<Path>
     */
    public function ancestors(): Sequence
    {
        $ancestors = [];

        for ($parent = $this->parent(); $parent->isSome(); $parent = $parent->unwrap()->parent()) {
            $ancestors[] = $parent->unwrap();
        }

        return Sequence::fromArray($ancestors);
    }

    /**
     * None for /.
     *
     * @return Option<Str>
     */
    public function fileName(): Option
    {
        $fileName = \basename($this->path);

        /** @var Option<Str> */
        return $fileName === '' ? Option::none() : Option::some(Str::from($fileName));
    }

    /**
     * Compares whole components: /usr/loc is not a prefix of /usr/local.
     * The empty prefix matches any path. The result has no leading separator.
     *
     * @return Result<Path, PrefixNotFound>
     */
    public function stripPrefix(string | self $prefix): Result
    {
        $prefix = $prefix instanceof self ? $prefix->path : $prefix;

        if ($prefix === '') {
            return Result::ok(new self($this->path));
        }

        $remaining = $this->componentsAfter($prefix);

        if ($remaining === null) {
            return Result::err(new PrefixNotFound(\sprintf(
                "Prefix '%s' not found in path '%s'",
                $prefix,
                $this->path,
            )));
        }

        return Result::ok(new self(\implode('/', $remaining)));
    }

    /** Compares whole components, like stripPrefix(): /usr/local starts with /usr, not with /us. */
    public function startsWith(string | self $prefix): bool
    {
        $prefix = $prefix instanceof self ? $prefix->path : $prefix;

        return $prefix === '' || $this->componentsAfter($prefix) !== null;
    }

    /**
     * Compares whole components, like startsWith(): /usr/local/bin ends with local/bin, not with in.
     * An absolute $suffix must be the whole path.
     */
    public function endsWith(string | self $suffix): bool
    {
        $suffix = $suffix instanceof self ? $suffix->path : $suffix;
        $selfParts = self::components($this->path);
        $suffixParts = self::components($suffix);

        if (\str_starts_with($suffix, '/')) {
            return \str_starts_with($this->path, '/') && $selfParts === $suffixParts;
        }

        return $suffixParts === [] || \array_slice($selfParts, -\count($suffixParts)) === $suffixParts;
    }

    /**
     * Without the last extension.
     *
     * @return Option<Str>
     */
    public function fileStem(): Option
    {
        // '' for / as well, whose basename is ''.
        $fileStem = \pathinfo(\basename($this->path), \PATHINFO_FILENAME);

        return $fileStem === '' ? Option::none() : Option::some(Str::from($fileStem));
    }

    /**
     * Without the dot.
     *
     * @return Option<Str>
     */
    public function extension(): Option
    {
        $extension = \pathinfo($this->path, \PATHINFO_EXTENSION);

        return $extension === '' ? Option::none() : Option::some(Str::from($extension));
    }

    /** An absolute $path replaces this one. */
    public function join(string | self $path): self
    {
        $path = $path instanceof self ? $path : self::from($path);

        if ($path->isAbsolute()) {
            return new self($path->path);
        }

        return new self($this->path . \DIRECTORY_SEPARATOR . $path->path);
    }

    /** @return list<string>|null What follows $prefix, component by component; null if it is not a prefix. */
    private function componentsAfter(string $prefix): ?array
    {
        $selfParts = self::components($this->path);
        $prefixParts = self::components($prefix);
        $sameRoot = \str_starts_with($this->path, '/') === \str_starts_with($prefix, '/');

        return match (true) {
            $sameRoot && \array_slice($selfParts, 0, \count($prefixParts)) === $prefixParts => \array_slice($selfParts, \count($prefixParts)),
            default => null,
        };
    }

    /**
     * @return list<string>
     * @psalm-pure
     */
    private static function components(string $path): array
    {
        return \array_values(\array_filter(
            \explode('/', $path),
            static fn(string $p): bool => $p !== '' && $p !== '.',
        ));
    }
}
