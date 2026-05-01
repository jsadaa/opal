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

/**
 * Provides static methods for directory operations.
 *
 * All operations return Result objects to handle errors in a type-safe way.
 */
final readonly class Directory
{
    /**
     * Create a directory.
     *
     * Creates a new directory at the specified path with default permissions (0777).
     * The directory must not already exist. This method does not create parent directories.
     *
     * @param string|Path $path The path for the new directory
     * @return Result<Unit, CreateFailed|AlreadyExists>
     */
    public static function create(string | Path $path): Result
    {
        $pathObj = \is_string($path) ? Path::of($path) : $path;

        if ($pathObj->isDir()) {
            /** @var Result<Unit, CreateFailed|AlreadyExists> */
            return Result::err(new AlreadyExists(\sprintf('Directory already exists: %s', $pathObj->toString())));
        }

        $result = @\mkdir($pathObj->toString(), 0777, false);

        if ($result === false) {
            /** @var Result<Unit, CreateFailed|AlreadyExists> */
            return Result::err(new CreateFailed(\sprintf('Failed to create directory: %s', $pathObj->toString())));
        }

        /** @var Result<Unit, CreateFailed|AlreadyExists> */
        return Result::ok(Unit::new());
    }

    /**
     * Recursively create a directory and all parent directories.
     *
     * Creates a directory and all of its parent components if they are missing.
     * This is equivalent to `mkdir -p` on Unix systems.
     *
     * If this function returns an error, some of the parent directories
     * might have been created already, resulting in a partial directory structure.
     *
     * @param string|Path $path The path for the new directory
     * @return Result<Unit, CreateFailed>
     */
    public static function createAll(string | Path $path): Result
    {
        $path = \is_string($path) ? Path::of($path) : $path;

        $results = $path
            ->ancestors()
            ->insertAt(0, Option::some($path))
            ->reverse()
            ->filter(static fn(Option $ancestor) => $ancestor->isSome() && !$ancestor->unwrap()->exists())
            ->map(static fn(Option $ancestor) => self::create($ancestor->unwrap()));

        foreach ($results as $created) {
            if ($created->isErr()) {
                /** @var Result<Unit, CreateFailed> */
                return $created;
            }
        }

        /** @var Result<Unit, CreateFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Remove a directory.
     *
     * Removes the specified directory if it exists and is empty.
     * Returns an error if the directory is not empty or cannot be removed.
     *
     * @param string|Path $path The directory to remove
     * @return Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType>
     */
    public static function remove(string | Path $path): Result
    {
        $pathObj = \is_string($path) ? Path::of($path) : $path;

        if (!$pathObj->exists()) {
            /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
            return Result::err(new DirectoryNotFound(\sprintf('Directory does not exist: %s', $pathObj->toString())));
        }

        if (!$pathObj->isDir()) {
            /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $pathObj->toString())));
        }

        // Check if the directory is empty (including hidden files)
        $dirContent = \glob($pathObj->toString() . '/{*,.[!.]*,..?*}', \GLOB_BRACE | \GLOB_NOSORT);

        if ($dirContent === false) {
            /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
            return Result::err(new RemoveFailed(\sprintf('Failed to check directory contents: %s', $pathObj->toString())));
        }

        if (!empty($dirContent)) {
            /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
            return Result::err(new DirectoryNotEmpty(\sprintf('Directory is not empty: %s', $pathObj->toString())));
        }

        $result = @\rmdir($pathObj->toString());

        if ($result === false) {
            /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
            return Result::err(new RemoveFailed(\sprintf('Failed to remove directory: %s', $pathObj->toString())));
        }

        /** @var Result<Unit, RemoveFailed|DirectoryNotEmpty|DirectoryNotFound|InvalidFileType> */
        return Result::ok(Unit::new());
    }

    /**
     * Remove a directory and all its contents.
     *
     * Recursively removes a directory and all its contents, including subdirectories.
     * This is equivalent to `rm -rf` on Unix systems.
     *
     * This operation is irreversible and should be used with extreme caution.
     * If this method fails during the removal process due to permissions or other issues,
     * it may result in partial removal of the directory structure.
     *
     * @param string|Path $path The directory to remove
     * @return Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied>
     */
    public static function removeAll(string | Path $path): Result
    {
        $path = \is_string($path) ? Path::of($path) : $path;

        if (!$path->exists()) {
            /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
            return Result::err(new DirectoryNotFound(\sprintf('Directory does not exist: %s', $path->toString())));
        }

        if (!$path->isDir()) {
            /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $path->toString())));
        }

        $dir = @\opendir($path->toString());

        if ($dir === false) {
            /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
            return Result::err(new RemoveFailed(\sprintf('Failed to open directory: %s', $path->toString())));
        }

        while (false !== ($file = \readdir($dir))) {
            if (($file !== '.') && ($file !== '..')) {
                $full = $path->toString() . '/' . $file;

                if (\is_dir($full)) {
                    $subDirResult = self::removeAll(Path::of($full));

                    if ($subDirResult->isErr()) {
                        \closedir($dir);

                        /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
                        return $subDirResult;
                    }
                } else {
                    $result = File::remove($full);

                    if ($result->isErr()) {
                        \closedir($dir);

                        /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
                        return $result;
                    }
                }
            }
        }

        \closedir($dir);

        $result = @\rmdir($path->toString());

        if ($result === false) {
            /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
            return Result::err(new RemoveFailed(\sprintf('Failed to remove directory: %s', $path->toString())));
        }

        /** @var Result<Unit, DirectoryNotFound|RemoveFailed|InvalidFileType|PermissionDenied> */
        return Result::ok(Unit::new());
    }

    /**
     * Rename a directory.
     *
     * Renames or moves a directory from one location to another.
     * The source directory must exist and be readable, the target directory must not exist.
     *
     * PHP's rename() function is not always reliable with directories across different
     * filesystems. If it fails, this method falls back to using system commands (mv)
     * via proc_open() for better compatibility.
     *
     * @param Path $sourcePath The source directory path
     * @param Path $destPath The destination directory path
     * @return Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied>
     */
    public static function rename(Path $sourcePath, Path $destPath): Result
    {
        if (!$sourcePath->exists()) {
            /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new DirectoryNotFound(\sprintf('Source directory does not exist: %s', $sourcePath->toString())));
        }

        if (!$sourcePath->isDir()) {
            /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new InvalidFileType(\sprintf('Source directory is not a directory: %s', $sourcePath->toString())));
        }

        if ($destPath->exists()) {
            /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new RenameFailed(\sprintf('Destination directory already exists: %s', $destPath->toString())));
        }

        $meta = Metadata::of($sourcePath);

        if ($meta->isOk() && !$meta->unwrap()->permissions()->isReadable()) {
            /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new PermissionDenied(\sprintf('Source directory is not readable: %s', $sourcePath->toString())));
        }

        $result = @\rename($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            // As rename is not really reliable with directories, we fall back to using the command line
            $cmd = ['mv', $sourcePath->toString(), $destPath->toString()];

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
                /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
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

            $return_code = \proc_close($process);

            if ($return_code !== 0) {
                /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
                return Result::err(new RenameFailed(\sprintf('Failed to rename directory: %s to %s (%s)', $sourcePath->toString(), $destPath->toString(), \is_string($stderr) ? $stderr : 'unknown error')));
            }
        }

        /** @var Result<Unit, InvalidFileType|DirectoryNotFound|RenameFailed|PermissionDenied> */
        return Result::ok(Unit::new());
    }

    /**
     * Read directory contents.
     *
     * Lists all entries in a directory, returning a Sequence of Path objects.
     * The result does not include "." and ".." entries.
     *
     * @param string|Path $path The directory path to read
     * @return Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType>
     */
    public static function read(string | Path $path): Result
    {
        $path = \is_string($path) ? Path::of($path) : $path;

        if (!$path->exists()) {
            /** @var Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType> */
            return Result::err(new DirectoryNotFound(\sprintf('Path does not exist: %s', $path)));
        }

        if (!$path->isDir()) {
            /** @var Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType> */
            return Result::err(new InvalidFileType(\sprintf('Path is not a directory: %s', $path)));
        }

        $contents = @\scandir($path->toString());

        if ($contents === false) {
            /** @var Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType> */
            return Result::err(new ReadFailed(\sprintf('Failed to read directory: %s', $path)));
        }

        /** @var Result<Sequence<Path>, DirectoryNotFound|ReadFailed|InvalidFileType> */
        return Result::ok(
            Sequence::ofArray($contents)
                ->filter(static fn(string $item) => $item !== '.' && $item !== '..')
                ->map(static fn(string $item) => $path->join(Path::of($item))),
        );
    }

    /**
     * Apply permissions to a directory.
     *
     * @param string|Path $path The directory path
     * @param Permissions $permissions The permissions to apply
     * @return Result<Unit, PermissionDenied>
     */
    public static function chmod(string | Path $path, Permissions $permissions): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;

        if (!@\chmod($pathStr, $permissions->mode())) {
            /** @var Result<Unit, PermissionDenied> */
            return Result::err(
                new PermissionDenied(\sprintf(
                    'Failed to set permissions %o on %s',
                    $permissions->mode(),
                    $pathStr,
                )),
            );
        }

        /** @var Result<Unit, PermissionDenied> */
        return Result::ok(Unit::new());
    }
}
