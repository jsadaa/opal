<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\Exception\InvalidFileType;
use Opal\Filesystem\Exception\LinkFailed;
use Opal\Filesystem\Exception\ReadFailed;
use Opal\Filesystem\Exception\SymlinkFailed;
use Opal\Internal\Platform;
use Opal\Result\Result;
use Opal\Type\Unit;

/**
 * Provides static methods for link operations (hard links and symbolic links).
 *
 * All operations return Result objects to handle errors in a type-safe way.
 */
final readonly class Link
{
    /**
     * Create a hard link.
     *
     * Creates a hard link at the destination pointing to the source file.
     * Hard links share the same inode as the original file and must be on the same filesystem.
     *
     * It may eventually work with directories, but on Linux, hardlinking to a directory is not permitted.
     *
     * @param string|Path $source The source file path
     * @param string|Path $dest The destination link path
     * @return Result<Unit, FileNotFound|AlreadyExists|LinkFailed>
     */
    public static function hard(string | Path $source, string | Path $dest): Result
    {
        Platform::ensureUnix();

        $sourcePath = $source instanceof Path ? $source : Path::of($source);
        $destPath = $dest instanceof Path ? $dest : Path::of($dest);

        if (!$sourcePath->exists()) {
            /** @var Result<Unit, FileNotFound|AlreadyExists|LinkFailed> */
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $sourcePath->toString())));
        }

        if ($destPath->exists()) {
            /** @var Result<Unit, FileNotFound|AlreadyExists|LinkFailed> */
            return Result::err(new AlreadyExists(\sprintf('Destination file already exists: %s', $destPath->toString())));
        }

        $result = @\link($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            /** @var Result<Unit, FileNotFound|AlreadyExists|LinkFailed> */
            return Result::err(new LinkFailed(\sprintf('Failed to create hard link: %s to %s', $sourcePath, $destPath)));
        }

        /** @var Result<Unit, FileNotFound|AlreadyExists|LinkFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Create a symbolic link.
     *
     * Creates a symbolic link (symlink) at the destination pointing to the source.
     * Unlike hard links, symbolic links can point to files or directories and can cross filesystems.
     * Symbolic links become invalid (broken) if the target is moved or deleted.
     *
     * The source path must exist, the destination path must not exist.
     *
     * @param string|Path $source The target path that the link will point to
     * @param string|Path $dest The path where the symbolic link will be created
     * @return Result<Unit, SymlinkFailed|FileNotFound|AlreadyExists>
     */
    public static function sym(string | Path $source, string | Path $dest): Result
    {
        Platform::ensureUnix();

        $sourcePath = \is_string($source) ? Path::of($source) : $source;
        $destPath = \is_string($dest) ? Path::of($dest) : $dest;

        if (!$sourcePath->exists()) {
            /** @var Result<Unit, SymlinkFailed|FileNotFound|AlreadyExists> */
            return Result::err(new FileNotFound(\sprintf('Source path "%s" does not exist', $sourcePath->toString())));
        }

        if ($destPath->exists()) {
            /** @var Result<Unit, SymlinkFailed|FileNotFound|AlreadyExists> */
            return Result::err(new AlreadyExists(\sprintf('Destination path "%s" already exists', $destPath->toString())));
        }

        $result = @\symlink($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            /** @var Result<Unit, SymlinkFailed|FileNotFound|AlreadyExists> */
            return Result::err(new SymlinkFailed(\sprintf('Failed to create soft link: %s to %s', $sourcePath->toString(), $destPath->toString())));
        }

        /** @var Result<Unit, SymlinkFailed|FileNotFound|AlreadyExists> */
        return Result::ok(Unit::new());
    }

    /**
     * Read the target path of a symlink.
     *
     * Returns the target path that the symlink points to.
     * This does not resolve the target path further if it is also a symlink.
     *
     * @param string|Path $path The symlink to read
     * @return Result<Path, InvalidFileType|ReadFailed>
     */
    public static function read(string | Path $path): Result
    {
        $path = \is_string($path) ? Path::of($path) : $path;

        if (!$path->isSymlink()) {
            /** @var Result<Path, InvalidFileType|ReadFailed> */
            return Result::err(new InvalidFileType(\sprintf('Path is not a link: %s', $path->toString())));
        }

        $concretePath = @\readlink($path->toString());

        if ($concretePath === false) {
            /** @var Result<Path, InvalidFileType|ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to read link: %s', $path->toString())));
        }

        /** @var Result<Path, InvalidFileType|ReadFailed> */
        return Result::ok(Path::of($concretePath));
    }
}
