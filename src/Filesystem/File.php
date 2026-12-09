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

/** Open OS file handle, mutable on purpose. The destructor closes a forgotten handle. */
final class File
{
    /** @var resource */
    private $handle;
    private Path $path;
    private OpenMode $mode;

    /** @param resource $handle */
    private function __construct($handle, Path $path, OpenMode $mode)
    {
        $this->handle = $handle;
        $this->path = $path;
        $this->mode = $mode;
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * Read-only by default: a write returns Err(WriteFailed). Pass OpenMode::ReadWrite to write.
     *
     * @return Result<self, FileNotFound|InvalidFileType|PermissionDenied>
     */
    public static function open(string | Path $path, OpenMode $mode = OpenMode::Read): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);
        $pathStr = $path->toString();

        if (!\file_exists($pathStr)) {
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $pathStr)));
        }

        if (!\is_file($pathStr)) {
            return Result::err(new InvalidFileType(\sprintf('Not a regular file: %s', $pathStr)));
        }

        if (!\is_readable($pathStr) || ($mode === OpenMode::ReadWrite && !\is_writable($pathStr))) {
            return Result::err(new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)));
        }

        $handle = @\fopen($pathStr, self::fopenMode($mode));

        if ($handle === false) {
            // stat allowed the access but fopen still failed: ACL, locking,
            // or TOCTOU race. Fall back on the underlying error message.
            $error = \error_get_last();
            $message = $error['message'] ?? '';

            if (\stripos($message, 'permission denied') !== false) {
                return Result::err(new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)));
            }

            return Result::err(new FileNotFound(\sprintf('Failed to open file: %s', $pathStr)));
        }

        return Result::ok(new self($handle, $path, $mode));
    }

    /**
     * Opens the new file for reading and writing.
     *
     * @return Result<self, AlreadyExists|CreateFailed>
     */
    public static function create(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);
        $pathStr = $path->toString();

        // x+b: exclusive create, read+write, binary
        $handle = @\fopen($pathStr, 'x+b');

        if ($handle === false) {
            if (\file_exists($pathStr)) {
                return Result::err(new AlreadyExists(\sprintf('File already exists: %s', $pathStr)));
            }

            return Result::err(new CreateFailed(\sprintf('Failed to create file: %s', $pathStr)));
        }

        return Result::ok(new self($handle, $path, OpenMode::ReadWrite));
    }

    /**
     * Streams with copy() and overwrites $destination.
     *
     * @return Result<Unit, FileNotFound|InvalidFileType|WriteFailed>
     */
    public static function copy(string | Path $source, string | Path $destination): Result
    {
        $sourcePath = $source instanceof Path ? $source : Path::from($source);
        $destPath = $destination instanceof Path ? $destination : Path::from($destination);
        $sourceStr = $sourcePath->toString();
        $destStr = $destPath->toString();

        if (!\file_exists($sourceStr)) {
            return Result::err(new FileNotFound(\sprintf('Source file does not exist: %s', $sourceStr)));
        }

        if (!\is_file($sourceStr)) {
            return Result::err(new InvalidFileType(\sprintf('Source is not a regular file: %s', $sourceStr)));
        }

        if (!@\copy($sourceStr, $destStr)) {
            return Result::err(new WriteFailed(\sprintf('Failed to copy %s to %s', $sourceStr, $destStr)));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Replaces $dest if it exists.
     *
     * @return Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied>
     */
    public static function rename(string | Path $source, string | Path $dest): Result
    {
        $sourcePath = $source instanceof Path ? $source : Path::from($source);
        $destPath = $dest instanceof Path ? $dest : Path::from($dest);

        if (!$sourcePath->exists()) {
            return Result::err(new FileNotFound(\sprintf('Source file does not exist: %s', $sourcePath->toString())));
        }

        if (!$sourcePath->isFile()) {
            return Result::err(new InvalidFileType(\sprintf('Source file is not a file: %s', $sourcePath->toString())));
        }

        $result = @\rename($sourcePath->toString(), $destPath->toString());

        if ($result === false) {
            // Renaming needs write access to both parent directories, not to the file itself.
            // A missing parent is not writable either, but that is no permission problem.
            $deniedParent = static fn(Path $path): bool => \is_dir(\dirname($path->toString())) && !\is_writable(\dirname($path->toString()));

            if ($deniedParent($sourcePath) || $deniedParent($destPath)) {
                return Result::err(new PermissionDenied(\sprintf('Permission denied to rename file: %s to %s', $sourcePath->toString(), $destPath->toString())));
            }

            return Result::err(new RenameFailed(\sprintf('Failed to rename file: %s to %s', $sourcePath->toString(), $destPath->toString())));
        }

        return Result::ok(Unit::new());
    }

    /** @return Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
    public static function remove(string | Path $path): Result
    {
        $path = $path instanceof Path ? $path : Path::from($path);

        if (!$path->exists()) {
            return Result::err(new FileNotFound(\sprintf('File does not exist: %s', $path)));
        }

        if (!$path->isFile()) {
            return Result::err(new InvalidFileType(\sprintf('Path is not a file: %s', $path)));
        }

        $result = @\unlink($path->toString());

        if ($result === false) {
            // Removing needs write access to the parent directory, not to the file itself.
            if (!\is_writable(\dirname($path->toString()))) {
                return Result::err(new PermissionDenied(\sprintf('Permission denied to remove file: %s', $path)));
            }

            return Result::err(new RemoveFailed(\sprintf('Failed to remove file: %s', $path)));
        }

        return Result::ok(Unit::new());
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

    /** @return Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
    public static function readString(string | Path $path): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;

        if (!\file_exists($pathStr)) {
            return Result::err(new FileNotFound(\sprintf('File not found: %s', $pathStr)));
        }

        if (!\is_file($pathStr)) {
            return Result::err(new InvalidFileType(\sprintf('Not a regular file: %s', $pathStr)));
        }

        $content = @\file_get_contents($pathStr);

        if ($content === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $pathStr)));
        }

        return Result::ok(Str::from($content));
    }

    /**
     * Creates the file or replaces its content.
     *
     * @return Result<Unit, WriteFailed>
     */
    public static function writeString(string | Path $path, string | Str $data): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        $result = @\file_put_contents($pathStr, $dataStr);

        if ($result === false) {
            return Result::err(new WriteFailed(\sprintf('Failed to write file: %s', $pathStr)));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Creates the file if needed.
     *
     * @return Result<Unit, WriteFailed>
     */
    public static function appendString(string | Path $path, string | Str $data): Result
    {
        $pathStr = $path instanceof Path ? $path->toString() : $path;
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        $result = @\file_put_contents($pathStr, $dataStr, \FILE_APPEND);

        if ($result === false) {
            return Result::err(new WriteFailed(\sprintf('Failed to append to file: %s', $pathStr)));
        }

        return Result::ok(Unit::new());
    }

    /**
     * Reads from the start and leaves the position at the end.
     *
     * @return Result<Str, ReadFailed>
     */
    public function readAll(): Result
    {
        \rewind($this->handle);
        $content = @\stream_get_contents($this->handle);

        if ($content === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $this->path->toString())));
        }

        return Result::ok(Str::from($content));
    }

    /**
     * Keeps the line break. None at the end of the file.
     *
     * @return Result<Option<Str>, ReadFailed>
     */
    public function readLine(): Result
    {
        if (\feof($this->handle)) {
            return Result::ok(Option::none());
        }

        $line = @\fgets($this->handle);

        if ($line === false) {
            if (\feof($this->handle)) {
                return Result::ok(Option::none());
            }

            return Result::err(new ReadFailed(\sprintf('Failed to read line from: %s', $this->path->toString())));
        }

        return Result::ok(Option::some(Str::from($line)));
    }

    /**
     * Fewer bytes near the end of the file, '' past it.
     *
     * @return Result<Str, ReadFailed>
     */
    public function readChunk(int $size): Result
    {
        $data = @\fread($this->handle, $size);

        if ($data === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to read chunk from: %s', $this->path->toString())));
        }

        return Result::ok(Str::from($data));
    }

    /**
     * Reads the whole file from the start, into memory.
     *
     * @return Result<Sequence<int>, ReadFailed>
     */
    public function bytes(): Result
    {
        $readResult = $this->readAll();

        if ($readResult->isErr()) {
            return Result::err($readResult->unwrapErr());
        }

        $content = $readResult->unwrap()->toString();

        if ($content === '') {
            /** @var Sequence<int> $empty */
            $empty = Sequence::new();

            return Result::ok($empty);
        }

        /** @var array<int, int>|false $bytes */
        $bytes = \unpack('C*', $content);

        if ($bytes === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to unpack bytes from: %s', $this->path->toString())));
        }

        return Result::ok(Sequence::fromArray($bytes));
    }

    /**
     * Returns the number of bytes written.
     *
     * @return Result<int, WriteFailed>
     */
    public function write(string | Str $data): Result
    {
        $data = $data instanceof Str ? $data->toString() : $data;
        $bytes = @\fwrite($this->handle, $data);

        if ($bytes === false) {
            return Result::err(new WriteFailed(\sprintf('Failed to write to: %s', $this->path->toString())));
        }

        return Result::ok($bytes);
    }

    /**
     * Writes at the end of the file and stays there. Returns the number of bytes written.
     *
     * @return Result<int, WriteFailed>
     */
    public function append(string | Str $data): Result
    {
        \fseek($this->handle, 0, \SEEK_END);

        return $this->write($data);
    }

    /**
     * Replaces the content through a temporary file and a rename, then reopens the handle on the new file.
     * The file keeps the permission bits of the original but belongs to the current user.
     * Not durable across a crash: see writeAtomicSync().
     *
     * @return Result<Unit, WriteFailed>
     */
    public function writeAtomic(string | Str $data): Result
    {
        return $this->writeAtomicWithDurability($data, false);
    }

    /**
     * Like writeAtomic(), with fsync() before the rename. PHP cannot fsync a directory:
     * the rename is as durable as the filesystem's journal makes it.
     *
     * @return Result<Unit, WriteFailed>
     */
    public function writeAtomicSync(string | Str $data): Result
    {
        return $this->writeAtomicWithDurability($data, true);
    }

    /** @return Result<Unit, WriteFailed> */
    public function flush(): Result
    {
        if (!@\fflush($this->handle)) {
            return Result::err(new WriteFailed(\sprintf('Failed to flush: %s', $this->path->toString())));
        }

        return Result::ok(Unit::new());
    }

    /**
     * $offset counts bytes from the start.
     *
     * @return Result<Unit, ReadFailed>
     */
    public function seek(int $offset): Result
    {
        if (\fseek($this->handle, $offset) === -1) {
            return Result::err(new ReadFailed(\sprintf('Failed to seek in: %s', $this->path->toString())));
        }

        return Result::ok(Unit::new());
    }

    /** @return Result<Unit, ReadFailed> */
    public function rewind(): Result
    {
        if (!\rewind($this->handle)) {
            return Result::err(new ReadFailed(\sprintf('Failed to rewind: %s', $this->path->toString())));
        }

        return Result::ok(Unit::new());
    }

    public function path(): Path
    {
        return $this->path;
    }

    /** @return Result<Metadata, FileNotFound|InvalidMetadata> */
    public function metadata(): Result
    {
        return Metadata::read($this->path);
    }

    /**
     * Reads the size from the open handle (fstat()).
     *
     * @return Result<int, ReadFailed>
     */
    public function size(): Result
    {
        $stat = @\fstat($this->handle);

        if ($stat === false) {
            return Result::err(new ReadFailed(\sprintf('Failed to get size of: %s', $this->path->toString())));
        }

        return Result::ok($stat['size']);
    }

    /** @return Result<Unit, PermissionDenied> */
    public function setPermissions(Permissions $permissions): Result
    {
        return self::chmod($this->path, $permissions);
    }

    /** @return Result<Unit, TimestampFailed> */
    public function setModified(SystemTime $time): Result
    {
        return $this->setTimes(FileTimes::new()->withModified($time));
    }

    /**
     * Applies the access and modification times that are set, to the second. Ignores the creation time.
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
            return Result::ok(Unit::new());
        }

        $accessedTimestamp = $accessed->isSome() ? $accessed->unwrap()->seconds() : $currentAccessed;
        $modifiedTimestamp = $modified->isSome() ? $modified->unwrap()->seconds() : $currentModified;

        if (!@\touch($pathStr, $modifiedTimestamp, $accessedTimestamp)) {
            return Result::err(new TimestampFailed(\sprintf('Failed to set timestamps for: %s', $pathStr)));
        }

        return Result::ok(Unit::new());
    }

    /** Safe to call twice. */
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
     * Closes the file after the callback, even if it throws. The callback's Result is returned as is.
     *
     * @template T
     * @template E
     * @param callable(File): Result<T, E> $callback
     * @return Result<T, FileNotFound|InvalidFileType|PermissionDenied|E>
     */
    public static function withOpen(string | Path $path, callable $callback, OpenMode $mode = OpenMode::Read): Result
    {
        $fileResult = self::open($path, $mode);

        if ($fileResult->isErr()) {
            return Result::err($fileResult->unwrapErr());
        }

        $file = $fileResult->unwrap();

        try {
            return $callback($file);
        } finally {
            $file->close();
        }
    }

    /**
     * Closes the file after the callback, even if it throws. The callback's Result is returned as is.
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
            return Result::err($fileResult->unwrapErr());
        }

        $file = $fileResult->unwrap();

        try {
            return $callback($file);
        } finally {
            $file->close();
        }
    }

    /** @return Result<Unit, WriteFailed> */
    private function writeAtomicWithDurability(string | Str $data, bool $sync): Result
    {
        $pathStr = $this->path->toString();

        if ($this->mode === OpenMode::Read) {
            return Result::err(new WriteFailed(\sprintf('File is open read-only: %s', $pathStr)));
        }

        $tempPath = $pathStr . '.tmp.' . \bin2hex(\random_bytes(8));
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        // Exclusive creation: a file or link planted at the temp name makes the write fail instead of being followed.
        $temp = @\fopen($tempPath, 'xb');

        if ($temp === false) {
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

            return Result::err(new WriteFailed(\sprintf(
                'Failed to write temp file during atomic write: %s',
                $pathStr,
            )));
        }

        /** @psalm-suppress InvalidPropertyAssignmentValue Handle is immediately reassigned */
        \fclose($this->handle);

        if (!@\rename($tempPath, $pathStr)) {
            @\unlink($tempPath);

            $reopen = @\fopen($pathStr, self::fopenMode($this->mode));

            if ($reopen !== false) {
                $this->handle = $reopen;
            }

            return Result::err(new WriteFailed(\sprintf(
                'Failed to rename temp file during atomic write: %s',
                $pathStr,
            )));
        }

        $newHandle = @\fopen($pathStr, self::fopenMode($this->mode));

        if ($newHandle === false) {
            return Result::err(new WriteFailed(\sprintf(
                'Failed to reopen file after atomic write: %s',
                $pathStr,
            )));
        }

        $this->handle = $newHandle;

        return Result::ok(Unit::new());
    }

    private static function fopenMode(OpenMode $mode): string
    {
        return match ($mode) {
            OpenMode::Read => 'rb',
            OpenMode::ReadWrite => 'r+b',
        };
    }
}
