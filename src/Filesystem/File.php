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
use Opal\Internal\ParentDirectory;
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
        return self::regularFile(Path::from($path))
            ->flatMap(static function(Path $path) use ($mode): Result {
                $pathStr = $path->toString();

                if (!\is_readable($pathStr) || ($mode === OpenMode::ReadWrite && !\is_writable($pathStr))) {
                    return Result::err(new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)));
                }

                $handle = @\fopen($pathStr, self::fopenMode($mode));

                if ($handle !== false) {
                    return Result::ok(new self($handle, $path, $mode));
                }

                // The checks above passed but fopen() failed (ACL, lock, race): go by its message.
                return Result::err(match (true) {
                    \stripos(\error_get_last()['message'] ?? '', 'permission denied') !== false => new PermissionDenied(\sprintf('Permission denied: %s', $pathStr)),
                    default => new FileNotFound(\sprintf('Failed to open file: %s', $pathStr)),
                });
            });
    }

    /**
     * Opens the new file for reading and writing.
     *
     * @return Result<self, AlreadyExists|CreateFailed>
     */
    public static function create(string | Path $path): Result
    {
        $path = Path::from($path);
        $pathStr = $path->toString();

        // x+b: exclusive create, read+write, binary
        $handle = @\fopen($pathStr, 'x+b');

        if ($handle !== false) {
            return Result::ok(new self($handle, $path, OpenMode::ReadWrite));
        }

        return Result::err(match (true) {
            \file_exists($pathStr) => new AlreadyExists(\sprintf('File already exists: %s', $pathStr)),
            default => new CreateFailed(\sprintf('Failed to create file: %s', $pathStr)),
        });
    }

    /**
     * Streams with copy() and overwrites $destination.
     *
     * @return Result<Unit, FileNotFound|InvalidFileType|WriteFailed>
     */
    public static function copy(string | Path $source, string | Path $destination): Result
    {
        $destStr = (string) $destination;

        return self::regularFile(Path::from($source))
            ->flatMap(static fn(Path $source): Result => match (true) {
                @\copy($source->toString(), $destStr) => Result::ok(Unit::new()),
                default => Result::err(new WriteFailed(\sprintf('Failed to copy %s to %s', $source, $destStr))),
            });
    }

    /**
     * Replaces $dest if it exists.
     *
     * @return Result<Unit, InvalidFileType|FileNotFound|RenameFailed|PermissionDenied>
     */
    public static function rename(string | Path $source, string | Path $dest): Result
    {
        $destStr = (string) $dest;

        return self::regularFile(Path::from($source))
            ->flatMap(static function(Path $source) use ($destStr): Result {
                $sourceStr = $source->toString();

                if (@\rename($sourceStr, $destStr)) {
                    return Result::ok(Unit::new());
                }

                return Result::err(match (true) {
                    ParentDirectory::deniesWrite($sourceStr) || ParentDirectory::deniesWrite($destStr) => new PermissionDenied(\sprintf('Permission denied to rename file: %s to %s', $sourceStr, $destStr)),
                    default => new RenameFailed(\sprintf('Failed to rename file: %s to %s', $sourceStr, $destStr)),
                });
            });
    }

    /** @return Result<Unit, RemoveFailed|PermissionDenied|InvalidFileType|FileNotFound> */
    public static function remove(string | Path $path): Result
    {
        return self::regularFile(Path::from($path))
            ->flatMap(static function(Path $path): Result {
                $pathStr = $path->toString();

                if (@\unlink($pathStr)) {
                    return Result::ok(Unit::new());
                }

                return Result::err(match (true) {
                    ParentDirectory::deniesWrite($pathStr) => new PermissionDenied(\sprintf('Permission denied to remove file: %s', $pathStr)),
                    default => new RemoveFailed(\sprintf('Failed to remove file: %s', $pathStr)),
                });
            });
    }

    /** @return Result<Unit, PermissionDenied> */
    public static function chmod(string | Path $path, Permissions $permissions): Result
    {
        $pathStr = (string) $path;

        return match (true) {
            @\chmod($pathStr, $permissions->mode()) => Result::ok(Unit::new()),
            default => Result::err(new PermissionDenied(\sprintf('Failed to set permissions %o on %s', $permissions->mode(), $pathStr))),
        };
    }

    /** @return Result<Str, FileNotFound|InvalidFileType|ReadFailed> */
    public static function readString(string | Path $path): Result
    {
        return self::regularFile(Path::from($path))
            ->flatMap(static function(Path $path): Result {
                $content = @\file_get_contents($path->toString());

                return match (true) {
                    $content === false => Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $path))),
                    default => Result::ok(Str::from($content)),
                };
            });
    }

    /**
     * Creates the file or replaces its content.
     *
     * @return Result<Unit, WriteFailed>
     */
    public static function writeString(string | Path $path, string | Str $data): Result
    {
        $pathStr = (string) $path;

        return match (true) {
            @\file_put_contents($pathStr, (string) $data) === false => Result::err(new WriteFailed(\sprintf('Failed to write file: %s', $pathStr))),
            default => Result::ok(Unit::new()),
        };
    }

    /**
     * Creates the file if needed.
     *
     * @return Result<Unit, WriteFailed>
     */
    public static function appendString(string | Path $path, string | Str $data): Result
    {
        $pathStr = (string) $path;

        return match (true) {
            @\file_put_contents($pathStr, (string) $data, \FILE_APPEND) === false => Result::err(new WriteFailed(\sprintf('Failed to append to file: %s', $pathStr))),
            default => Result::ok(Unit::new()),
        };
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

        return match (true) {
            $content === false => Result::err(new ReadFailed(\sprintf('Failed to read file: %s', $this->path->toString()))),
            default => Result::ok(Str::from($content)),
        };
    }

    /**
     * Keeps the line break. None at the end of the file.
     *
     * @return Result<Option<Str>, ReadFailed>
     */
    public function readLine(): Result
    {
        $line = @\fgets($this->handle);

        return match (true) {
            $line !== false => Result::ok(Option::some(Str::from($line))),
            \feof($this->handle) => Result::ok(Option::none()),
            default => Result::err(new ReadFailed(\sprintf('Failed to read line from: %s', $this->path->toString()))),
        };
    }

    /**
     * Fewer bytes near the end of the file, '' past it.
     *
     * @return Result<Str, ReadFailed>
     */
    public function readChunk(int $size): Result
    {
        $data = @\fread($this->handle, $size);

        return match (true) {
            $data === false => Result::err(new ReadFailed(\sprintf('Failed to read chunk from: %s', $this->path->toString()))),
            default => Result::ok(Str::from($data)),
        };
    }

    /**
     * Reads the whole file from the start, into memory.
     *
     * @return Result<Sequence<int>, ReadFailed>
     */
    public function bytes(): Result
    {
        return $this
            ->readAll()
            ->map(static fn(Str $content): Sequence => $content->bytes());
    }

    /**
     * Returns the number of bytes written.
     *
     * @return Result<int, WriteFailed>
     */
    public function write(string | Str $data): Result
    {
        $bytes = @\fwrite($this->handle, (string) $data);

        return match (true) {
            $bytes === false => Result::err(new WriteFailed(\sprintf('Failed to write to: %s', $this->path->toString()))),
            default => Result::ok($bytes),
        };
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
     * Replaces the content through a temporary file and a rename; the handle then points to the new file.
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
        return match (true) {
            @\fflush($this->handle) => Result::ok(Unit::new()),
            default => Result::err(new WriteFailed(\sprintf('Failed to flush: %s', $this->path->toString()))),
        };
    }

    /**
     * $offset counts bytes from the start.
     *
     * @return Result<Unit, ReadFailed>
     */
    public function seek(int $offset): Result
    {
        return match (true) {
            \fseek($this->handle, $offset) === -1 => Result::err(new ReadFailed(\sprintf('Failed to seek in: %s', $this->path->toString()))),
            default => Result::ok(Unit::new()),
        };
    }

    /** @return Result<Unit, ReadFailed> */
    public function rewind(): Result
    {
        return match (true) {
            \rewind($this->handle) => Result::ok(Unit::new()),
            default => Result::err(new ReadFailed(\sprintf('Failed to rewind: %s', $this->path->toString()))),
        };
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

        return match (true) {
            $stat === false => Result::err(new ReadFailed(\sprintf('Failed to get size of: %s', $this->path->toString()))),
            default => Result::ok($stat['size']),
        };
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
        $accessed = $times->accessed();
        $modified = $times->modified();

        if ($accessed->isNone() && $modified->isNone()) {
            return Result::ok(Unit::new());
        }

        $seconds = static fn(SystemTime $time): int => $time->seconds();
        $accessedTimestamp = $accessed->mapOrElse($seconds, static fn(): int => self::timeOrNow(@\fileatime($pathStr)));
        $modifiedTimestamp = $modified->mapOrElse($seconds, static fn(): int => self::timeOrNow(@\filemtime($pathStr)));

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
        return self::open($path, $mode)->flatMap(static fn(File $file): Result => $file->closeAfter($callback));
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
        return self::create($path)->flatMap(static fn(File $file): Result => $file->closeAfter($callback));
    }

    /** @return Result<Unit, WriteFailed> */
    private function writeAtomicWithDurability(string | Str $data, bool $sync): Result
    {
        $pathStr = $this->path->toString();

        if ($this->mode === OpenMode::Read) {
            return Result::err(new WriteFailed(\sprintf('File is open read-only: %s', $pathStr)));
        }

        $tempPath = $pathStr . '.tmp.' . \bin2hex(\random_bytes(8));
        $dataStr = (string) $data;

        // Exclusive creation: a file or link planted at the temp name makes the write fail instead of being followed.
        // Read-write: this handle becomes the file's after the rename, so the file is never reopened.
        $temp = @\fopen($tempPath, 'x+b');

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

        if (!$written) {
            \fclose($temp);
            @\unlink($tempPath);

            return Result::err(new WriteFailed(\sprintf(
                'Failed to write temp file during atomic write: %s',
                $pathStr,
            )));
        }

        if (!@\rename($tempPath, $pathStr)) {
            \fclose($temp);
            @\unlink($tempPath);

            return Result::err(new WriteFailed(\sprintf(
                'Failed to rename temp file during atomic write: %s',
                $pathStr,
            )));
        }

        \rewind($temp);
        /** @psalm-suppress InvalidPropertyAssignmentValue Handle is immediately reassigned */
        \fclose($this->handle);
        $this->handle = $temp;

        return Result::ok(Unit::new());
    }

    /** @return Result<Path, FileNotFound|InvalidFileType> */
    private static function regularFile(Path $path): Result
    {
        return match (true) {
            !$path->exists() => Result::err(new FileNotFound(\sprintf('File not found: %s', $path))),
            !$path->isFile() => Result::err(new InvalidFileType(\sprintf('Not a regular file: %s', $path))),
            default => Result::ok($path),
        };
    }

    /**
     * @template T
     * @template E
     * @param callable(File): Result<T, E> $callback
     * @return Result<T, E>
     */
    private function closeAfter(callable $callback): Result
    {
        try {
            return $callback($this);
        } finally {
            $this->close();
        }
    }

    private static function timeOrNow(int | false $time): int
    {
        return $time === false ? \time() : $time;
    }

    private static function fopenMode(OpenMode $mode): string
    {
        return match ($mode) {
            OpenMode::Read => 'rb',
            OpenMode::ReadWrite => 'r+b',
        };
    }
}
