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
    public static function of(string | Str $path): self
    {
        return new self($path instanceof Str ? $path->toString() : $path);
    }

    public function exists(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \file_exists($this->path);
    }

    /** False for a symlink, even to a file. */
    public function isFile(): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \is_file($this->path) && !\is_link($this->path);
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

        if ($canonicalPath === false) {
            return Result::err(new InvalidPath(\sprintf("Failed to canonicalize path '%s'", $this->path)));
        }

        return Result::ok(new self($canonicalPath));
    }

    public function toString(): string
    {
        return $this->path;
    }

    public function toStr(): Str
    {
        return Str::of($this->path);
    }

    /**
     * None for / and for a bare name such as file.txt.
     *
     * @return Option<Path>
     */
    public function parent(): Option
    {
        $parentPath = \dirname($this->path);

        if ($parentPath === '.' || $parentPath === $this->path) {
            return Option::none();
        }

        return Option::some(new self($parentPath));
    }

    /**
     * From the parent up to /, always ending with None.
     *
     * @return Sequence<Option<Path>>
     */
    public function ancestors(): Sequence
    {
        /** @var Sequence<Option<Path>> $ancestors */
        $ancestors = Sequence::new();
        $parent = $this->parent();

        if ($parent->isNone()) {
            return $ancestors->add($parent);
        }

        while ($parent->isSome()) {
            $ancestors = $ancestors->add($parent);
            $parent = $parent->unwrap()->parent();
        }

        return $ancestors->add(Option::none());
    }

    /**
     * None for /.
     *
     * @return Option<Str>
     */
    public function fileName(): Option
    {
        $fileName = \basename($this->path);

        if ($fileName === '') {
            return Option::none();
        }

        /** @var Option<Str> */
        return Option::some(Str::of($fileName));
    }

    /**
     * Compares whole components: /usr/loc is not a prefix of /usr/local.
     * The empty prefix matches any path. The result has no leading separator.
     *
     * @return Result<Path, PrefixNotFound>
     */
    public function stripPrefix(string $prefix): Result
    {
        if ($prefix === '') {
            return Result::ok(new self($this->path));
        }

        $selfAbsolute = \str_starts_with($this->path, '/');
        $prefixAbsolute = \str_starts_with($prefix, '/');
        $selfParts = self::components($this->path);
        $prefixParts = self::components($prefix);

        if ($selfAbsolute !== $prefixAbsolute || \count($prefixParts) > \count($selfParts)) {
            return Result::err(new PrefixNotFound(\sprintf(
                "Prefix '%s' not found in path '%s'",
                $prefix,
                $this->path,
            )));
        }

        foreach ($prefixParts as $i => $component) {
            if ($selfParts[$i] !== $component) {
                return Result::err(new PrefixNotFound(\sprintf(
                    "Prefix '%s' not found in path '%s'",
                    $prefix,
                    $this->path,
                )));
            }
        }

        $remaining = \array_slice($selfParts, \count($prefixParts));

        return Result::ok(new self(\implode('/', $remaining)));
    }

    /** Plain string comparison, unlike stripPrefix(). */
    public function startsWith(string $prefix): bool
    {
        return \str_starts_with($this->path, $prefix);
    }

    /** Plain string comparison, unlike stripPrefix(). */
    public function endsWith(string $suffix): bool
    {
        return \str_ends_with($this->path, $suffix);
    }

    /**
     * Without the last extension.
     *
     * @return Option<Str>
     */
    public function fileStem(): Option
    {
        $fileName = \basename($this->path);

        if ($fileName === '') {
            return Option::none();
        }

        $fileStem = \pathinfo($fileName, \PATHINFO_FILENAME);

        if ($fileStem === '') {
            return Option::none();
        }

        return Option::some(Str::of($fileStem));
    }

    /**
     * Without the dot.
     *
     * @return Option<Str>
     */
    public function extension(): Option
    {
        $extension = \pathinfo($this->path, \PATHINFO_EXTENSION);

        if ($extension === '') {
            return Option::none();
        }

        return Option::some(Str::of($extension));
    }

    /** An absolute $path replaces this one. */
    public function join(self $path): self
    {
        if ($path->isAbsolute()) {
            return new self($path->path);
        }

        return new self($this->path . \DIRECTORY_SEPARATOR . $path->path);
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
