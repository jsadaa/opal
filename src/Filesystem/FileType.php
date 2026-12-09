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
     * A stat() mode cannot show a symlink: use an lstat() mode.
     *
     * @psalm-pure
     */
    public static function fromMode(int $mode): self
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
