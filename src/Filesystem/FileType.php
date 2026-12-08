<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * A symlink is reported as Symlink whatever its target.
 *
 * @psalm-immutable
 */
enum FileType
{
    case RegularFile;
    case Directory;
    case Symlink;

    /**
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     */
    public static function of(string | Path $path): self
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;

        if (\is_link($pathStr)) {
            return self::Symlink;
        }

        if (\is_dir($pathStr)) {
            return self::Directory;
        }

        return self::RegularFile;
    }

    /**
     * A stat() mode cannot show a symlink: use an lstat() mode or of().
     *
     * @psalm-pure
     */
    public static function ofMode(int $mode): self
    {
        if (($mode & 0xF000) === 0x4000) {
            return self::Directory;
        }

        if (($mode & 0xF000) === 0xA000) {
            return self::Symlink;
        }

        return self::RegularFile;
    }

    public function isFile(): bool
    {
        return $this === self::RegularFile;
    }

    public function isDir(): bool
    {
        return $this === self::Directory;
    }

    public function isSymLink(): bool
    {
        return $this === self::Symlink;
    }
}
