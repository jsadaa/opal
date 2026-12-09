<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * A symlink is reported as Symlink whatever its target. Other covers FIFOs, sockets and devices.
 *
 * @psalm-immutable
 */
enum FileType
{
    case RegularFile;
    case Directory;
    case Symlink;
    case Other;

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
        return match ($mode & 0xF000) {
            0x8000 => self::RegularFile,
            0x4000 => self::Directory,
            0xA000 => self::Symlink,
            default => self::Other,
        };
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
