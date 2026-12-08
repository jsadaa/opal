<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\Exception\InvalidMetadata;
use Opal\Result\Result;
use Opal\Time\SystemTime;

/**
 * Snapshot from a single lstat() call: describes a symlink itself and never refreshes.
 *
 * @psalm-immutable
 */
final readonly class Metadata {
    private function __construct(
        private Path $path,
        private FileType $fileType,
        private Permissions $permissions,
        private int $size,
        private SystemTime $modified,
        private SystemTime $accessed,
        private SystemTime $created,
    ) {}

    /**
     * @return Result<self, FileNotFound|InvalidMetadata>
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
     */
    public static function of(string | Path $path): Result {
        $path = $path instanceof Path ? $path : Path::of($path);
        $pathStr = $path->toString();

        $stat = @\lstat($pathStr);

        if ($stat === false) {
            if (!\file_exists($pathStr) && !\is_link($pathStr)) {
                return Result::err(new FileNotFound(\sprintf('Path does not exist: %s', $pathStr)));
            }

            return Result::err(new InvalidMetadata(\sprintf('Failed to read metadata for: %s', $pathStr)));
        }

        /** @psalm-suppress ArgumentTypeCoercion lstat() timestamps are always >= 0 */
        return Result::ok(new self(
            $path,
            FileType::ofMode($stat['mode']),
            Permissions::of($stat['mode'] & 07777),
            $stat['size'],
            SystemTime::ofTimestamp($stat['mtime']),
            SystemTime::ofTimestamp($stat['atime']),
            SystemTime::ofTimestamp($stat['ctime']),
        ));
    }

    public function path(): Path
    {
        return $this->path;
    }

    public function fileType(): FileType
    {
        return $this->fileType;
    }

    /** @psalm-suppress ImpureMethodCall */
    public function isDir(): bool
    {
        return $this->fileType->isDir();
    }

    /** @psalm-suppress ImpureMethodCall */
    public function isFile(): bool
    {
        return $this->fileType->isFile();
    }

    /** @psalm-suppress ImpureMethodCall */
    public function isSymLink(): bool
    {
        return $this->fileType->isSymLink();
    }

    /** For a symlink, the link's own size; for a directory, depends on the platform. */
    public function size(): int
    {
        return $this->size;
    }

    public function permissions(): Permissions
    {
        return $this->permissions;
    }

    public function modified(): SystemTime
    {
        return $this->modified;
    }

    /** May lag on a filesystem mounted with noatime. */
    public function accessed(): SystemTime
    {
        return $this->accessed;
    }

    /** On Linux, usually the inode change time (ctime), not the creation time. */
    public function created(): SystemTime
    {
        return $this->created;
    }
}
