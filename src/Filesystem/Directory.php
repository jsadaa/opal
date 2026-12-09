<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Collection\Sequence;
use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\CreateFailed;
use Opal\Filesystem\Exception\DirectoryNotEmpty;
use Opal\Filesystem\Exception\DirectoryNotFound;
use Opal\Filesystem\Exception\InvalidFileType;
use Opal\Filesystem\Exception\PermissionDenied;
use Opal\Filesystem\Exception\ReadFailed;
use Opal\Filesystem\Exception\RemoveFailed;
use Opal\Filesystem\Exception\RenameFailed;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Type\Unit;

final readonly class Directory
{
    /**
     * Mode 0777 minus the umask. Does not create the parents.
     *
     * @return Result<Unit, CreateFailed|AlreadyExists>
     */
    public static function create(string | Path $path): Result
    {
        $pathObj = $path instanceof Path ? $path : Path::from($path);

        if ($pathObj->isDir()) {
            return Result::err(new AlreadyExists(\sprintf('Directory already exists: %s', $pathObj->toString())));
        }

        $result = @\mkdir($pathObj->toString(), 0777, false);

        if ($result === false) {
            return Result::err(new CreateFailed(\sprintf('Failed to create directory: %s', $pathObj->toString())));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Like mkdir -p. After an error, some parents may already exist.
     *
     * @return Result<Unit, CreateFailed>
     */
    public static function createAll(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);

        $results = $path
            ->ancestors()
            ->insertAt(0, Option::some($path))
            ->reverse()
            ->filter(static fn(Option $ancestor) => $ancestor->isSome() && !$ancestor->unwrap()->exists())
            ->map(static fn(Option $ancestor) => self::create($ancestor->unwrap()));

        foreach ($results as $created) {
            // A directory created concurrently since the exists() check is what we wanted.
            if ($created->isErrAnd(static fn(\Throwable $e) => !$e instanceof AlreadyExists)) {
                return Result::err(new CreateFailed($created->unwrapErr()->getMessage()));
            }
        }

        return Result::ok(Unit::new());
    }

    /** @return Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
    public static function remove(string | Path $path): Result
    {
        $pathObj = $path instanceof Path ? $path : Path::from($path);

        if (!$pathObj->exists()) {
            return Result::err(new DirectoryNotFound(\sprintf('Directory does not exist: %s', $pathObj->toString())));
        }

        if (!$pathObj->isDir()) {
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $pathObj->toString())));
        }

        $entries = @\scandir($pathObj->toString());

        if ($entries === false) {
            return Result::err(new RemoveFailed(\sprintf('Failed to check directory contents: %s', $pathObj->toString())));
        }

        if (\count($entries) > 2) {
            return Result::err(new DirectoryNotEmpty(\sprintf('Directory is not empty: %s', $pathObj->toString())));
        }

        $result = @\rmdir($pathObj->toString());

        if ($result === false) {
            return Result::err(new RemoveFailed(\sprintf('Failed to remove directory: %s', $pathObj->toString())));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Like rm -rf. Symlinks are removed, never followed; if $path is a symlink, only the link is removed.
     * After an error, part of the tree may already be gone.
     *
     * @return Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType>
     */
    public static function removeAll(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);
        $pathStr = $path->toString();

        if (\is_link($pathStr)) {
            return self::removeEntry($pathStr);
        }

        if (!\file_exists($pathStr)) {
            return Result::err(new DirectoryNotFound(\sprintf('Directory does not exist: %s', $pathStr)));
        }

        if (!\is_dir($pathStr)) {
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $pathStr)));
        }

        return self::removeTree($pathStr);
    }

    /**
     * $destPath must not exist. Falls back to mv when rename() fails, for example across filesystems.
     *
     * @return Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied>
     */
    public static function rename(string | Path $sourcePath, string | Path $destPath): Result
    {
        $sourcePath = $sourcePath instanceof Path ? $sourcePath : Path::from($sourcePath);
        $destPath = $destPath instanceof Path ? $destPath : Path::from($destPath);

        if (!$sourcePath->exists()) {
            return Result::err(new DirectoryNotFound(\sprintf('Source directory does not exist: %s', $sourcePath->toString())));
        }

        if (!$sourcePath->isDir()) {
            return Result::err(new InvalidFileType(\sprintf('Source directory is not a directory: %s', $sourcePath->toString())));
        }

        if ($destPath->exists()) {
            return Result::err(new RenameFailed(\sprintf('Destination directory already exists: %s', $destPath->toString())));
        }

        $result = @\rename($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            // Renaming needs write access to both parent directories, not read access to the directory itself.
            // A missing parent is not writable either, but that is no permission problem: mv reports it.
            $deniedParent = static fn(Path $path): bool => \is_dir(\dirname($path->toString())) && !\is_writable(\dirname($path->toString()));

            if ($deniedParent($sourcePath) || $deniedParent($destPath)) {
                return Result::err(new PermissionDenied(\sprintf('Permission denied to rename directory: %s to %s', $sourcePath->toString(), $destPath->toString())));
            }

            $cmd = ['mv', '--', $sourcePath->toString(), $destPath->toString()];

            $process = \proc_open(
                $cmd,
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                null,
                null,
                ['bypass_shell' => true],
            );

            if (!\is_resource($process)) {
                return Result::err(new RenameFailed(\sprintf('Failed to rename directory: %s to %s', $sourcePath->toString(), $destPath->toString())));
            }

            // Close stdin first to signal EOF to the child, then fully drain
            // stdout and stderr before closing them. Closing a pipe before its
            // buffer is read can deadlock the child if it writes past the
            // pipe-buffer size.
            \fclose($pipes[0]);
            \stream_get_contents($pipes[1]);
            $stderr = \stream_get_contents($pipes[2]);
            \fclose($pipes[1]);
            \fclose($pipes[2]);

            $returnCode = \proc_close($process);

            if ($returnCode !== 0) {
                return Result::err(new RenameFailed(\sprintf('Failed to rename directory: %s to %s (%s)', $sourcePath->toString(), $destPath->toString(), \is_string($stderr) ? $stderr : 'unknown error')));
            }
        }

        return Result::ok(Unit::new());
    }

    /**
     * Leaves out . and ..
     *
     * @return Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType>
     */
    public static function read(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);

        if (!$path->exists()) {
            return Result::err(new DirectoryNotFound(\sprintf('Path does not exist: %s', $path)));
        }

        if (!$path->isDir()) {
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $path)));
        }

        $contents = @\scandir($path->toString());

        if ($contents === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to read directory: %s', $path)));
        }

        return Result::ok(
            Sequence::fromArray($contents)
                ->filter(static fn(string $item) => $item !== '.' && $item !== '..')
                ->map(static fn(string $item) => $path->join(Path::from($item))),
        );
    }

    /** @return Result<Unit, PermissionDenied> */
    public static function chmod(string | Path $path, Permissions $permissions): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;

        if (!@\chmod($pathStr, $permissions->mode())) {
            return Result::err(
                new PermissionDenied(\sprintf(
                    'Failed to set permissions %o on %s',
                    $permissions->mode(),
                    $pathStr,
                )),
            );
        }

        return Result::ok(Unit::new());
    }

    /** @return Result<Unit, RemoveFailed> */
    private static function removeTree(string $dir): Result
    {
        $entries = @\scandir($dir);

        if ($entries === false) {
            return Result::err(new RemoveFailed(\sprintf('Failed to read directory: %s', $dir)));
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $entryPath = $dir . '/' . $entry;

            // is_link() first: is_dir() follows links, and recursing through one would delete outside the tree.
            $result = !\is_link($entryPath) && \is_dir($entryPath)
                ? self::removeTree($entryPath)
                : self::removeEntry($entryPath);

            if ($result->isErr()) {
                return $result;
            }
        }

        if (!@\rmdir($dir)) {
            return Result::err(new RemoveFailed(\sprintf('Failed to remove directory: %s', $dir)));
        }

        return Result::ok(Unit::new());
    }

    /** @return Result<Unit, RemoveFailed> */
    private static function removeEntry(string $path): Result
    {
        if (!@\unlink($path)) {
            return Result::err(new RemoveFailed(\sprintf('Failed to remove file: %s', $path)));
        }

        return Result::ok(Unit::new());
    }
}
