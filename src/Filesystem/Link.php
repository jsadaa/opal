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

final readonly class Link
{
    /**
     * Same filesystem only; Linux refuses directories.
     *
     * @return Result<Unit, FileNotFound|AlreadyExists|LinkFailed>
     */
    public static function hard(string | Path $source, string | Path $dest): Result
    {
        Platform::ensureUnix();

        $sourcePath = $source instanceof Path ? $source : Path::of($source);
        $destPath = $dest instanceof Path ? $dest : Path::of($dest);

        if (!$sourcePath->exists()) {
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $sourcePath->toString())));
        }

        if ($destPath->exists() || $destPath->isSymLink()) {
            return Result::err(new AlreadyExists(\sprintf('Destination file already exists: %s', $destPath->toString())));
        }

        $result = @\link($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            return Result::err(new LinkFailed(\sprintf('Failed to create hard link: %s to %s', $sourcePath, $destPath)));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Stores $source as is, like symlink(2): a relative $source resolves from the directory of $dest,
     * and it need not exist. $dest must not exist, not even as a broken link, which PHP's symlink() would follow.
     *
     * @return Result<Unit, SymlinkFailed|AlreadyExists>
     */
    public static function sym(string | Path $source, string | Path $dest): Result
    {
        Platform::ensureUnix();

        $sourcePath = $source instanceof Path ? $source : Path::of($source);
        $destPath = $dest instanceof Path ? $dest : Path::of($dest);

        if ($destPath->exists() || $destPath->isSymLink()) {
            return Result::err(new AlreadyExists(\sprintf('Destination path "%s" already exists', $destPath->toString())));
        }

        $result = @\symlink($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            return Result::err(new SymlinkFailed(\sprintf('Failed to create symbolic link: %s to %s', $sourcePath->toString(), $destPath->toString())));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Does not follow further links.
     *
     * @return Result<Path, InvalidFileType|ReadFailed>
     */
    public static function read(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::of($path);

        if (!$path->isSymLink()) {
            return Result::err(new InvalidFileType(\sprintf('Path is not a link: %s', $path->toString())));
        }

        $concretePath = @\readlink($path->toString());

        if ($concretePath === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to read link: %s', $path->toString())));
        }

        return Result::ok(Path::of($concretePath));
    }
}
