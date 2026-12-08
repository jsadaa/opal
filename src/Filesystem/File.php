<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Collection\Sequence;
use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\CreateFailed;
use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\Exception\InvalidFileType;
use Opal\Filesystem\Exception\InvalidMetadata;
use Opal\Filesystem\Exception\PermissionDenied;
use Opal\Filesystem\Exception\ReadFailed;
use Opal\Filesystem\Exception\RemoveFailed;
use Opal\Filesystem\Exception\RenameFailed;
use Opal\Filesystem\Exception\TimestampFailed;
use Opal\Filesystem\Exception\WriteFailed;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Time\SystemTime;
use Opal\Type\Str;
use Opal\Type\Unit;

/**
 * Represents an open file handle for streaming and complex operations.
 *
 * This class wraps a mutable OS file handle and is intentionally NOT
 * marked @psalm-immutable, following the same pattern as Process.
 */
final class File
{
    /** @var resource */
    private $handle;
    private Path $path;

    /**
     * @param resource $handle
     */
    private function __construct($handle, Path $path)
    {
        $this->handle = $handle;
        $this->path = $path;
    }

    /**
     * Safety net: close the handle if not explicitly closed.
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * Open an existing file for reading and writing.
     *
     * The file must exist and be a regular file.
     *
     * @return Result<self, FileNotFound|InvalidFileType|PermissionDenied>
     */
    public static function open(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::of($path);
        $pathStr = $path->toString();

        if (!\file_exists($pathStr)) {
            /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $pathStr)));
        }

        if (!\is_file($pathStr)) {
            /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
            return Result::err(new InvalidFileType(\sprintf('Not a regular file: %s', $pathStr)));
        }

        if (!\is_readable($pathStr) || !\is_writable($pathStr)) {
            /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
            return Result::err(new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)));
        }

        $handle = @\fopen($pathStr, 'r+b');

        if ($handle === false) {
            // stat said readable+writable but fopen still failed: ACL, locking,
            // or TOCTOU race. Fall back on the underlying error message.
            $error = \error_get_last();
            $message = $error['message'] ?? '';

            if (\stripos($message, 'permission denied') !== false) {
                /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
                return Result::err(new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)));
            }

            /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
            return Result::err(new FileNotFound(\sprintf('Failed to open file: %s', $pathStr)));
        }

        /** @var Result<self, FileNotFound|InvalidFileType|PermissionDenied> */
        return Result::ok(new self($handle, $path));
    }

    /**
     * Create a new file for reading and writing.
     *
     * Fails if the file already exists.
     *
     * @return Result<self, AlreadyExists|CreateFailed>
     */
    public static function create(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::of($path);
        $pathStr = $path->toString();

        // x+b: exclusive create, read+write, binary
        $handle = @\fopen($pathStr, 'x+b');

        if ($handle === false) {
            if (\file_exists($pathStr)) {
                /** @var Result<self, AlreadyExists|CreateFailed> */
                return Result::err(new AlreadyExists(\sprintf('File already exists: %s', $pathStr)));
            }

            /** @var Result<self, AlreadyExists|CreateFailed> */
            return Result::err(new CreateFailed(\sprintf('Failed to create file: %s', $pathStr)));
        }

        /** @var Result<self, AlreadyExists|CreateFailed> */
        return Result::ok(new self($handle, $path));
    }

    /**
     * Copy a file.
     *
     * Uses PHP's native copy(), which handles streaming without loading the full content
     * into memory.
     *
     * @param string|Path $source The source file path
     * @param string|Path $destination The destination file path
     * @return Result<Unit, FileNotFound|InvalidFileType|WriteFailed>
     */
    public static function copy(string | Path $source, string | Path $destination): Result
    {
        $sourcePath = $source instanceof Path ? $source : Path::of($source);
        $destPath = $destination instanceof Path ? $destination : Path::of($destination);
        $sourceStr = $sourcePath->toString();
        $destStr = $destPath->toString();

        if (!\file_exists($sourceStr)) {
            /** @var Result<Unit, FileNotFound|InvalidFileType|WriteFailed> */
            return Result::err(new FileNotFound(\sprintf('Source file does not exist: %s', $sourceStr)));
        }

        if (!\is_file($sourceStr)) {
            /** @var Result<Unit, FileNotFound|InvalidFileType|WriteFailed> */
            return Result::err(new InvalidFileType(\sprintf('Source is not a regular file: %s', $sourceStr)));
        }

        if (!@\copy($sourceStr, $destStr)) {
            /** @var Result<Unit, FileNotFound|InvalidFileType|WriteFailed> */
            return Result::err(new WriteFailed(\sprintf('Failed to copy %s to %s', $sourceStr, $destStr)));
        }

        /** @var Result<Unit, FileNotFound|InvalidFileType|WriteFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Rename a file.
     *
     * Renames or moves a file from one location to another.
     * The source must be a regular file, not a directory.
     * This will replace the destination file if it exists.
     *
     * @param string|Path $source The source path
     * @param string|Path $dest The destination path
     * @return Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied>
     */
    public static function rename(string | Path $source, string | Path $dest): Result
    {
        $sourcePath = $source instanceof Path ? $source : Path::of($source);
        $destPath = $dest instanceof Path ? $dest : Path::of($dest);

        if (!$sourcePath->exists()) {
            /** @var Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new FileNotFound(\sprintf('Source file does not exist: %s', $sourcePath->toString())));
        }

        if (!$sourcePath->isFile()) {
            /** @var Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new InvalidFileType(\sprintf('Source file is not a file: %s', $sourcePath->toString())));
        }

        $result = @\rename($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            // Renaming needs write access to both parent directories, not to the file itself.
            if (!\is_writable(\dirname($sourcePath->toString())) || !\is_writable(\dirname($destPath->toString()))) {
                /** @var Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied> */
                return Result::err(new PermissionDenied(\sprintf('Permission denied to rename file: %s to %s', $sourcePath->toString(), $destPath->toString())));
            }

            /** @var Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied> */
            return Result::err(new RenameFailed(\sprintf('Failed to rename file: %s to %s', $sourcePath->toString(), $destPath->toString())));
        }

        /** @var Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied> */
        return Result::ok(Unit::new());
    }

    /**
     * Remove a file.
     *
     * The file must exist and be a regular file.
     *
     * @param string|Path $path The path to the file to remove
     * @return Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound>
     */
    public static function remove(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::of($path);

        if (!$path->exists()) {
            /** @var Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
            return Result::err(new FileNotFound(\sprintf('File does not exist: %s', $path)));
        }

        if (!$path->isFile()) {
            /** @var Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
            return Result::err(new InvalidFileType(\sprintf('Path is not a file: %s', $path)));
        }

        $result = @\unlink($path->toString());

        if ($result === false) {
            // Removing needs write access to the parent directory, not to the file itself.
            if (!\is_writable(\dirname($path->toString()))) {
                /** @var Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
                return Result::err(new PermissionDenied(\sprintf('Permission denied to remove file: %s', $path)));
            }

            /** @var Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
            return Result::err(new RemoveFailed(\sprintf('Failed to remove file: %s', $path)));
        }

        /** @var Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
        return Result::ok(Unit::new());
    }

    /**
     * Apply permissions to a file path.
     *
     * @param string|Path $path The file path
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

    /**
     * Read the entire content of a file as a string.
     *
     * @param string|Path $path The file path
     * @return Result<Str, FileNotFound|InvalidFileType|ReadFailed>
     */
    public static function readString(string | Path $path): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;

        if (!\file_exists($pathStr)) {
            /** @var Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $pathStr)));
        }

        if (!\is_file($pathStr)) {
            /** @var Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
            return Result::err(new InvalidFileType(\sprintf('Not a regular file: %s', $pathStr)));
        }

        $content = @\file_get_contents($pathStr);

        if ($content === false) {
            /** @var Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $pathStr)));
        }

        /** @var Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
        return Result::ok(Str::of($content));
    }

    /**
     * Write a string to a file, replacing any existing content.
     *
     * @param string|Path $path The file path
     * @param string|Str $data The content to write
     * @return Result<Unit, WriteFailed>
     */
    public static function writeString(string | Path $path, string | Str $data): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        $result = @\file_put_contents($pathStr, $dataStr);

        if ($result === false) {
            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf('Failed to write file: %s', $pathStr)));
        }

        /** @var Result<Unit, WriteFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Append a string to a file, creating it if it does not exist.
     *
     * @param string|Path $path The file path
     * @param string|Str $data The content to append
     * @return Result<Unit, WriteFailed>
     */
    public static function appendString(string | Path $path, string | Str $data): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        $result = @\file_put_contents($pathStr, $dataStr, \FILE_APPEND);

        if ($result === false) {
            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf('Failed to append to file: %s', $pathStr)));
        }

        /** @var Result<Unit, WriteFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Read the entire file content from the beginning.
     *
     * Rewinds to the start, reads everything, then leaves the position at EOF.
     *
     * @return Result<Str, ReadFailed>
     */
    public function readAll(): Result
    {
        \rewind($this->handle);
        $content = @\stream_get_contents($this->handle);

        if ($content === false) {
            /** @var Result<Str, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $this->path->toString())));
        }

        /** @var Result<Str, ReadFailed> */
        return Result::ok(Str::of($content));
    }

    /**
     * Read a single line from the current position.
     *
     * Returns None when EOF is reached.
     *
     * @return Result<Option<Str>, ReadFailed>
     */
    public function readLine(): Result
    {
        if (\feof($this->handle)) {
            /** @var Result<Option<Str>, ReadFailed> */
            return Result::ok(Option::none());
        }

        $line = @\fgets($this->handle);

        if ($line === false) {
            if (\feof($this->handle)) {
                /** @var Result<Option<Str>, ReadFailed> */
                return Result::ok(Option::none());
            }

            /** @var Result<Option<Str>, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to read line from: %s', $this->path->toString())));
        }

        /** @var Result<Option<Str>, ReadFailed> */
        return Result::ok(Option::some(Str::of($line)));
    }

    /**
     * Read a chunk of bytes from the current position.
     *
     * May return fewer bytes than requested if EOF is reached.
     *
     * @return Result<Str, ReadFailed>
     */
    public function readChunk(int $size): Result
    {
        $data = @\fread($this->handle, $size);

        if ($data === false) {
            /** @var Result<Str, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to read chunk from: %s', $this->path->toString())));
        }

        /** @var Result<Str, ReadFailed> */
        return Result::ok(Str::of($data));
    }

    /**
     * Read the entire file as a Sequence of native int byte values (0-255).
     *
     * Rewinds to the start and reads all content.
     *
     * @return Result<Sequence<int>, ReadFailed>
     */
    public function bytes(): Result
    {
        $readResult = $this->readAll();

        if ($readResult->isErr()) {
            /** @var Result<Sequence<int>, ReadFailed> */
            return Result::err($readResult->unwrapErr());
        }

        $content = $readResult->unwrap()->toString();

        if ($content === '') {
            /** @var Result<Sequence<int>, ReadFailed> */
            return Result::ok(Sequence::ofArray([]));
        }

        $bytes = \unpack('C*', $content);

        if ($bytes === false) {
            /** @var Result<Sequence<int>, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to unpack bytes from: %s', $this->path->toString())));
        }

        /** @var Result<Sequence<int>, ReadFailed> */
        return Result::ok(Sequence::ofArray($bytes));
    }

    /**
     * Write data at the current position.
     *
     * @return Result<int, WriteFailed> The number of bytes written.
     */
    public function write(string | Str $data): Result
    {
        $data = $data instanceof Str ? $data->toString() : $data;
        $bytes = @\fwrite($this->handle, $data);

        if ($bytes === false) {
            /** @var Result<int, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf('Failed to write to: %s', $this->path->toString())));
        }

        /** @var Result<int, WriteFailed> */
        return Result::ok($bytes);
    }

    /**
     * Append data at the end of the file.
     *
     * Seeks to end, writes, then stays at the new position.
     *
     * @return Result<int, WriteFailed> The number of bytes written.
     */
    public function append(string | Str $data): Result
    {
        \fseek($this->handle, 0, \SEEK_END);

        return $this->write($data);
    }

    /**
     * Write data atomically using temp-file + rename.
     *
     * Replaces the entire file content. After the rename, the internal handle
     * is reopened to point to the new inode; any previously held references to
     * this File object's handle are no longer valid.
     *
     * The new file keeps the permission bits of the original, but belongs to the current user.
     *
     * Does not guarantee durability — use {@see self::writeAtomicSync} if the data
     * must survive a crash or power loss.
     *
     * @return Result<Unit, WriteFailed>
     */
    public function writeAtomic(string | Str $data): Result
    {
        return $this->writeAtomicWithDurability($data, false);
    }

    /**
     * Write data atomically and fsync the content before rename.
     *
     * Use for files whose content must survive a crash. PHP cannot fsync
     * directories — the directory entry's durability relies on the filesystem's
     * journaling.
     *
     * @return Result<Unit, WriteFailed>
     */
    public function writeAtomicSync(string | Str $data): Result
    {
        return $this->writeAtomicWithDurability($data, true);
    }

    /**
     * Flush buffered data to the OS.
     *
     * @return Result<Unit, WriteFailed>
     */
    public function flush(): Result
    {
        if (!@\fflush($this->handle)) {
            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf('Failed to flush: %s', $this->path->toString())));
        }

        /** @var Result<Unit, WriteFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Seek to a specific byte offset from the beginning.
     *
     * @return Result<Unit, ReadFailed>
     */
    public function seek(int $offset): Result
    {
        if (\fseek($this->handle, $offset) === -1) {
            /** @var Result<Unit, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to seek in: %s', $this->path->toString())));
        }

        /** @var Result<Unit, ReadFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Rewind to the beginning of the file.
     *
     * @return Result<Unit, ReadFailed>
     */
    public function rewind(): Result
    {
        if (!\rewind($this->handle)) {
            /** @var Result<Unit, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to rewind: %s', $this->path->toString())));
        }

        /** @var Result<Unit, ReadFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Get the path of this file.
     */
    public function path(): Path
    {
        return $this->path;
    }

    /**
     * Get a metadata snapshot for this file.
     *
     * @return Result<Metadata, FileNotFound|InvalidMetadata>
     */
    public function metadata(): Result
    {
        /** @var Result<Metadata, FileNotFound|InvalidMetadata> */
        return Metadata::of($this->path);
    }

    /**
     * Get the file size using the open handle.
     *
     * @return Result<int, ReadFailed>
     */
    public function size(): Result
    {
        $stat = @\fstat($this->handle);

        if ($stat === false) {
            /** @var Result<int, ReadFailed> */
            return Result::err(new ReadFailed(\sprintf('Failed to get size of: %s', $this->path->toString())));
        }

        /** @var Result<int, ReadFailed> */
        return Result::ok($stat['size']);
    }

    /**
     * Apply permissions to this file.
     *
     * @return Result<Unit, PermissionDenied>
     */
    public function setPermissions(Permissions $permissions): Result
    {
        return self::chmod($this->path, $permissions);
    }

    /**
     * Set the last modification time.
     *
     * @return Result<Unit, TimestampFailed>
     */
    public function setModified(SystemTime $time): Result
    {
        return $this->setTimes(FileTimes::new()->withModified($time));
    }

    /**
     * Set multiple timestamps at once.
     *
     * @return Result<Unit, TimestampFailed>
     */
    public function setTimes(FileTimes $times): Result
    {
        $pathStr = $this->path->toString();

        $currentAccessed = @\fileatime($pathStr);
        $currentModified = @\filemtime($pathStr);

        $currentAccessed = $currentAccessed === false ? \time() : $currentAccessed;
        $currentModified = $currentModified === false ? \time() : $currentModified;

        $accessed = $times->accessed();
        $modified = $times->modified();

        if ($accessed->isNone() && $modified->isNone()) {
            /** @var Result<Unit, TimestampFailed> */
            return Result::ok(Unit::new());
        }

        $accessedTimestamp = $accessed->isSome() ? $accessed->unwrap()->seconds() : $currentAccessed;
        $modifiedTimestamp = $modified->isSome() ? $modified->unwrap()->seconds() : $currentModified;

        if (!@\touch($pathStr, $modifiedTimestamp, $accessedTimestamp)) {
            /** @var Result<Unit, TimestampFailed> */
            return Result::err(new TimestampFailed(\sprintf('Failed to set timestamps for: %s', $pathStr)));
        }

        /** @var Result<Unit, TimestampFailed> */
        return Result::ok(Unit::new());
    }

    /**
     * Close the file handle.
     */
    public function close(): void
    {
        /**
         * @psalm-suppress RedundantConditionGivenDocblockType
         * @psalm-suppress InvalidPropertyAssignmentValue Handle becomes closed-resource
         */
        if (\is_resource($this->handle)) {
            \fclose($this->handle);
        }
    }

    /**
     * Open a file, pass it to a callback, and close it automatically.
     *
     * The callback must return a Result. This avoids double-wrapping
     * (`Result<Result<...>>`) when composing with other Result-returning operations.
     *
     * @template T
     * @template E
     * @param callable(File): Result<T, E> $callback
     * @return Result<T, FileNotFound|InvalidFileType|E>
     */
    public static function withOpen(string | Path $path, callable $callback): Result
    {
        $fileResult = self::open($path);

        if ($fileResult->isErr()) {
            /** @var Result<T, FileNotFound|InvalidFileType|E> */
            return $fileResult;
        }

        $file = $fileResult->unwrap();

        try {
            /** @var Result<T, FileNotFound|InvalidFileType|E> */
            return $callback($file);
        } finally {
            $file->close();
        }
    }

    /**
     * Create a file, pass it to a callback, and close it automatically.
     *
     * The callback must return a Result. Fails if the file already exists.
     *
     * @template T
     * @template E
     * @param callable(File): Result<T, E> $callback
     * @return Result<T, AlreadyExists|CreateFailed|E>
     */
    public static function withCreate(string | Path $path, callable $callback): Result
    {
        $fileResult = self::create($path);

        if ($fileResult->isErr()) {
            /** @var Result<T, AlreadyExists|CreateFailed|E> */
            return $fileResult;
        }

        $file = $fileResult->unwrap();

        try {
            /** @var Result<T, AlreadyExists|CreateFailed|E> */
            return $callback($file);
        } finally {
            $file->close();
        }
    }

    /**
     * @return Result<Unit, WriteFailed>
     */
    private function writeAtomicWithDurability(string | Str $data, bool $sync): Result
    {
        $pathStr = $this->path->toString();
        $tempPath = $pathStr . '.tmp.' . \bin2hex(\random_bytes(8));
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        // Exclusive creation: a file or link planted at the temp name makes the write fail instead of being followed.
        $temp = @\fopen($tempPath, 'xb');

        if ($temp === false) {
            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf(
                'Failed to create temp file during atomic write: %s',
                $pathStr,
            )));
        }

        // Copy the original mode before writing, so the content is never readable with wider permissions.
        $mode = @\fileperms($pathStr);

        $written = ($mode === false || @\chmod($tempPath, $mode & 07777)) &&
            @\fwrite($temp, $dataStr) === \strlen($dataStr) &&
            @\fflush($temp) &&
            (!$sync || @\fsync($temp));

        \fclose($temp);

        if (!$written) {
            @\unlink($tempPath);

            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf(
                'Failed to write temp file during atomic write: %s',
                $pathStr,
            )));
        }

        // Close current handle before rename
        /** @psalm-suppress InvalidPropertyAssignmentValue Handle is immediately reassigned */
        \fclose($this->handle);

        if (!@\rename($tempPath, $pathStr)) {
            @\unlink($tempPath);

            // Attempt to reopen the original file
            $reopen = @\fopen($pathStr, 'r+b');

            if ($reopen !== false) {
                $this->handle = $reopen;
            }

            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf(
                'Failed to rename temp file during atomic write: %s',
                $pathStr,
            )));
        }

        // Reopen the handle on the new file
        $newHandle = @\fopen($pathStr, 'r+b');

        if ($newHandle === false) {
            /** @var Result<Unit, WriteFailed> */
            return Result::err(new WriteFailed(\sprintf(
                'Failed to reopen file after atomic write: %s',
                $pathStr,
            )));
        }

        $this->handle = $newHandle;

        /** @var Result<Unit, WriteFailed> */
        return Result::ok(Unit::new());
    }
}
