# Filesystem Module

> [!WARNING]
> Unix-only. `Link::hard()` and `Link::sym()` fail with `\RuntimeException` on Windows; the rest of the module assumes a POSIX-style filesystem.

Types for files, directories, links, and filesystem metadata. `File` wraps an OS handle for streaming I/O; `Directory` and `Link` are static-method classes; `Metadata` is a point-in-time `lstat` snapshot; `Permissions` is a pure value object. All fallible operations return `Result`. See [Design: Mutable Resource Handles](./design.md#the-exception-mutable-handles-for-os-resources) for why `File` is not immutable.

## Table of Contents

- [File](#file)
- [Directory](#directory)
- [Link](#link)
- [FileTimes](#filetimes)
- [FileType](#filetype)
- [Metadata](#metadata)
- [Permissions](#permissions)
- [Error Handling](#error-handling)

## File

`File` wraps a mutable OS file handle. It is intentionally not immutable, following the same pattern as `Process`. The handle remains open until `close()` is called or the object is garbage-collected. All methods that accept a path argument accept both `string` and `Path` objects.

### Creation

#### Open

Opens an existing file for reading and writing. The file must exist and be a regular file.

```php
$result = File::open('/etc/hosts')
    ->flatMap(fn(File $file) => $file->readAll())
    ->match(
        static fn(Str $content) => $content->toString(),
        static fn($error) => $error->getMessage(),
    );

// Using a Path object
$path = Path::of('/etc/hosts');
$file = File::open($path)->unwrap();
```

#### Create

Creates a new empty file for reading and writing. The parent directory must exist. Fails with `AlreadyExists` if the file already exists (exclusive create). Use `withCreate` to write and auto-close atomically:

```php
File::withCreate(
    '/path/to/file.txt',
    static fn(File $file) => $file->write('Hello, world!'),
)
    ->match(
        static fn(int $written) => IO::println("Written: {} bytes", $written),
        static fn($error) => IO::eprintln($error->getMessage()),
    );
```

### Scoped Patterns

#### With Open

Opens a file, passes it to a callback, and closes it automatically. The callback must return a `Result`. This is the recommended pattern for short-lived file operations because it guarantees cleanup and avoids double-wrapping (`Result<Result<...>>`).

```php
// Read and transform in one expression
$upper = File::withOpen(
    '/path/to/data.txt', 
    static fn(File $file): Result => $file
        ->readAll()
        ->map(
            fn(Str $content) => $content
                ->toUppercase()
                ->toString(),
        ),
);

// Open -> read -> parse JSON via flatMap
$config = File::withOpen(
    '/path/to/config.json', 
    static fn(File $file): Result => $file
        ->readAll()
        ->map(fn(Str $content) => $content->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
);
```

#### With Create

Creates a file, passes it to a callback, and closes it automatically. The callback must return a `Result`. Fails if the file already exists.

```php
$result = File::withCreate(
    '/path/to/output.txt', 
    static fn(File $file): Result => $file->write('Hello, world!')
);
```

### Reading Operations

#### Read All

Reads the entire file content from the beginning. Rewinds to the start, reads everything, then leaves the position at EOF.

```php
$content = File::open('/path/to/data.txt')
    ->flatMap(fn(File $file) => $file->readAll())
    ->unwrapOr(Str::new());
    
IO::println($content);
```


#### Read Line

Reads a single line from the current position. Returns `Result<Option<Str>, ReadFailed>` — `None` when EOF is reached.

```php
File::open('/path/to/data.csv')
    ->flatMap(fn(File $file) => $file->readLine())
    ->match(
        fn(Option $line) => $line->map(fn(Str $h) => IO::println($h->trim()->toUpperCase())),
        fn(ReadFailed $error) => IO::eprintln("Failed to read file: {}", $error->getMessage()),
    );
```

#### Read Chunk

Reads a chunk of bytes from the current position. May return fewer bytes than requested if EOF is reached. This is the preferred approach for processing large files without loading the entire content into memory.

```php
$file = File::open('/path/to/large-file.bin')->unwrap();
$chunkSize = 1024;

while (true) {
    $chunk = $file->readChunk($chunkSize)->unwrap();

    if ($chunk->size() === 0) {
        break;
    }

    // Process chunk...
}

$file->close();
```

#### Bytes

Reads the entire file as a `Result<Sequence<int>, ReadFailed>`. Each element is a native `int` in the range 0--255. Rewinds to the start and reads all content. For large files, prefer `readChunk()` to avoid holding every byte in memory simultaneously.

```php
// Check JPEG file signature in the first two bytes
$isJpeg = File::withOpen(
    '/path/to/image.jpg',
    static fn(File $file) => $file->bytes(),
)
    ->map(static fn(Sequence $bytes) =>
        $bytes->get(0)->unwrapOr(0) === 0xFF
        && $bytes->get(1)->unwrapOr(0) === 0xD8
    )
    ->unwrapOr(false);
```

If you need `Integer` wrappers for interoperability with APIs expecting them, map over the sequence:

```php
$integers = $file
    ->bytes()
    ->map(static fn(Sequence $bytes) => $bytes->map(fn(int $b) => Integer::of($b)));
```

### Writing Operations

#### Write

Writes data at the current position. Accepts both `string` and `Str` values. Returns the number of bytes written as `Result<int, WriteFailed>`.

```php
File::withCreate(
    '/path/to/output.txt',
    static fn(File $file) => $file->write('Hello, world!'),
)
    ->match(
        static fn(int $written) => IO::println("Written {} bytes", $written),
        static fn(WriteFailed $e) => IO::eprintln("Failed to write file: {}", $e->getMessage()),
    );
```

#### Append

Seeks to end of file, then writes data. Returns the number of bytes written as `Result<int, WriteFailed>`.

```php
File::withOpen(
    '/var/log/app.log',
    static fn(File $file) => $file->append(date('Y-m-d H:i:s') . " Application started\n"),
)
    ->match(
        static fn(int $written) => IO::println("Appended {} bytes", $written),
        static fn(WriteFailed $e) => IO::eprintln("Failed to write file: {}", $e->getMessage()),
    );
```

#### Write Atomic

> [!IMPORTANT]
> Provides atomicity via temp-file + rename. Either the entire write succeeds or the original file remains unchanged. The handle is reopened after the rename.

```php
File::withOpen(
    '/path/to/config.json',
    static fn(File $file) => $file->writeAtomic(Json::encode($config)->unwrapOr($defaultConfig)),
)
    ->match(
        static fn(int $bytesWritten) => IO::println($bytesWritten),
        static fn(WriteFailed $e) => IO::eprintln("Failed to write file: {}", $e->getMessage()),
    );
```

#### Write Atomic Sync

> [!IMPORTANT]
> Same atomicity guarantee as `writeAtomic`, plus durability: `fsync()` on the temp file before rename and a sync of the parent directory's metadata after rename. Use this when the data must survive a system crash or power loss (e.g. configuration files, write-ahead logs).

```php
$file->writeAtomicSync($json)->unwrap();
```

#### Flush

Flushes buffered data to the OS. Returns `Result<Unit, WriteFailed>`.

```php
File::withCreate(
    '/path/to/output.txt',
    static fn(File $file) => $file
        ->write('important data')
        ->flatMap(fn() => $file->flush()),
)
    ->match(
        static fn() => IO::println('Flushed'),
        static fn(WriteFailed $e) => IO::eprintln("Failed to flush: {}", $e->getMessage()),
    );
```

### Navigation

#### Seek

Seeks to a specific byte offset from the beginning. Returns `Result<Unit, ReadFailed>`.

```php
File::withOpen(
    '/path/to/data.bin',
    static fn(File $file) => $file
        ->seek(100)
        ->flatMap(fn() => $file->readChunk(16)),
)
    ->match(
        static fn(Str $chunk) => IO::println($chunk),
        static fn(ReadFailed $e) => IO::eprintln("Failed to read: {}", $e->getMessage()),
    );
```

#### Rewind

Rewinds to the beginning of the file.

```php
$file = File::open('/path/to/data.txt')->unwrap();
$file->readAll()->unwrap(); // Position is now at EOF
$file->rewind()->unwrap();  // Back to start
$first = $file->readChunk(4)->unwrap(); // Read first 4 bytes again
$file->close();
```

### Metadata Operations

#### Path

Gets the path of this file.

```php
$file = File::open('/etc/hosts')->unwrap();
IO::println($file->path()); // /etc/hosts
$file->close();
```

#### Size

Gets the file size using the open handle (via `fstat`).

```php
File::withOpen(
    '/path/to/document.pdf', 
    static fn(File $file) => $file->size(),
)
    ->match(
        static fn(int $size) => IO::println('File size: ' . $size . ' bytes'),
        static fn(ReadFailed $e) => IO::eprintln("Failed to get file size: {}", $e->getMessage()),
    );
```

#### Metadata

Gets a metadata snapshot for this file. See the [Metadata](#metadata) section for details on the returned object.

```php
$sizeInKb = File::withOpen(
    '/path/to/doc.txt',
    static fn(File $file): Result => $file
        ->metadata()
        ->map(fn(Metadata $metadata) => $metadata->size() / 1024),
)
    ->unwrapOr(0.0);
```

#### Set Permissions

Applies permissions to this file.

```php
File::withOpen(
    '/path/to/script.sh',
    static fn(File $file) => $file->setPermissions(Permissions::of(0755)),
)
    ->match(
        static fn() => IO::println('Permissions set successfully'),
        static fn(PermissionDenied $e) => IO::eprintln("Failed to set permissions: {}", $e->getMessage()),
    );
```

#### Set Modified

Sets the last modification time.

```php
File::withOpen(
    '/path/to/document.txt',
    static fn(File $file) => $file->setModified(SystemTime::now()),
)
    ->match(
        static fn() => IO::println('Modified time set successfully'),
        static fn(TimestampFailed $e) => IO::eprintln("Failed to set modified time: {}", $e->getMessage()),
    );
```

#### Set Times

> [!WARNING]
> Creation time (`withCreated`) only takes effect on Windows and macOS. On Linux, this timestamp is silently ignored.

Sets multiple timestamps at once. `FileTimes` uses an immutable builder pattern where each setter returns a new instance.

```php
$now = SystemTime::now();
$times = FileTimes::new()
    ->withAccessed($now)
    ->withModified($now);

File::withOpen(
    '/path/to/document.txt',
    static fn(File $file) => $file->setTimes($times),
)
    ->match(
        static fn() => IO::println('Timestamps updated'),
        static fn(TimestampFailed $e) => IO::eprintln("Failed to set times: {}", $e->getMessage()),
    );
```

### Static File Operations

These operations do not require an open file handle. They operate on paths directly.

#### Copy

Copies a file using PHP's native `copy()`, which streams the content without loading it entirely into memory. Overwrites the destination if it already exists.

```php
File::copy('/path/to/source.txt', '/path/to/destination.txt')->unwrap();
```

#### Rename

Renames or moves a file. Replaces the destination if it exists.

```php
File::rename('/path/to/old.txt', '/path/to/new.txt')->unwrap();
```

#### Remove

Permanently deletes the file. This does not move the file to a trash folder.

```php
File::remove('/path/to/unwanted.txt')->unwrap();
```

#### Chmod

Applies permission mode bits to a file path.

```php
File::chmod('/path/to/file.txt', Permissions::of(0644))->unwrap();
```

#### Read String

Reads the entire content of a file as a `Str`. Does not require an open file handle.

```php
$content = File::readString('/path/to/file.txt'); // Result<Str, FileNotFound|InvalidFileType|ReadFailed>

$text = File::readString('/etc/hosts')->unwrapOr('');
```

#### Write String

Writes a string to a file, replacing any existing content. Does not require an open file handle.

```php
File::writeString('/path/to/output.txt', 'Hello, world!')->unwrap();
```

#### Append String

Appends a string to a file, creating it if it does not exist. Does not require an open file handle.

```php
File::appendString('/var/log/app.log', "New entry\n")->unwrap();
```

### Lifecycle

#### Close

Closes the file handle. Can be called multiple times safely (subsequent calls are no-ops). The destructor also closes the handle as a safety net, but explicit `close()` is preferred.

```php
$file = File::open('/path/to/file.txt')->unwrap();
// ... operations ...
$file->close();
$file->close(); // Safe, no-op
```

## Directory

`Directory` provides static methods for directory operations. It is a `final readonly class` with no instance state -- all methods are static.

### Create

Creates a new directory. Does not create parent directories.

```php
Directory::create('/path/to/new-directory')->unwrap();
```

### Create All

Recursively creates a directory and all parent directories. Equivalent to `mkdir -p`.

```php
Directory::createAll('/path/to/deeply/nested/directory')->unwrap();
```

### Remove

Removes an empty directory.

```php
$result = Directory::remove('/path/to/empty-directory');

if ($result->isErr()) {
    $error = $result->unwrapErr();

    if ($error instanceof DirectoryNotEmpty) {
        IO::println('Directory is not empty');
    }
}
```

### Remove All

> [!CAUTION]
> Permanently and recursively deletes all contents. Equivalent to `rm -rf`. There is no undo.

```php
Directory::removeAll('/path/to/directory')->unwrap();
```

### Rename

Renames or moves a directory. Falls back to system `mv` if PHP's `rename()` fails across filesystems.

```php
Directory::rename(Path::of('/old/dir'), Path::of('/new/dir'))->unwrap();
```

### Read

Reads directory contents as a `Sequence<Path>`, automatically excluding `.` and `..` entries.

```php
Directory::read('/var/log')
    ->unwrap()
    ->forEach(
        static function (Path $entry) {
            $name = $entry->fileName()->unwrapOr(Str::of('[No Name]'));
    
            if ($entry->isFile()) {
                IO::println("File: {}", $name);
            } elseif ($entry->isDir()) {
                IO::println("Directory: {}", $name);
            }
        }
    );

// Filter for .log files
$logFiles = Directory::read('/var/log')
    ->unwrap()
    ->filter(
        static fn(Path $entry) => $entry->isFile() && $entry
            ->extension()
            ->match(
                fn($ext) => $ext->eq('log'),
                fn() => false,
            ),
    );
```

### Chmod

Applies permission mode bits to a directory path.

```php
Directory::chmod('/path/to/dir', Permissions::of(0755))->unwrap();
```

## Link

`Link` provides static methods for creating and reading hard links and symbolic links. It is a `final readonly class` with no instance state.

### Hard Link

Creates a hard link. Must be on the same filesystem.

```php
Link::hard('/path/to/original.txt', '/path/to/hardlink.txt')->unwrap();
```

### Symbolic Link

Creates a symbolic link. Can cross filesystem boundaries.

```php
Link::sym('/path/to/target', '/path/to/link')->unwrap();
```

### Read Symlink

Reads the target path of a symlink.

```php
$target = Link::read('/var/www/html')->unwrap();
IO::println("Points to: {}", $target);
```

## FileTimes

The `FileTimes` class represents the various timestamps that can be set on a file. It uses an immutable builder pattern: each setter returns a new `FileTimes` instance, leaving the original unchanged.

### Creation

```php
$times = FileTimes::new(); // No timestamps set
```

### Setting Times

```php
$now = SystemTime::now();

$times = FileTimes::new()
    ->withAccessed($now)
    ->withModified($now)
    ->withCreated($now); // Only effective on Windows/macOS
```

### Getting Times

Each getter returns `Option<SystemTime>`.

```php
$times = FileTimes::new()->withModified(SystemTime::now());

$times->modified()->isSome(); // true
$times->accessed()->isSome(); // false
$times->created()->isSome();  // false
```

Chaining with Option:

```php
$modifiedLabel = $times
    ->modified()
    ->map(fn(SystemTime $time) => $time->seconds())
    ->match(
        fn(int $ts) => date('Y-m-d H:i:s', $ts),
        fn() => 'No modification time set',
    );
```

## FileType

`FileType` is a PHP native enum representing the type of a filesystem entry. It is determined via `lstat`-level checks.

> [!IMPORTANT]
> If a path is a symlink, `FileType::of()` reports `Symlink` regardless of the link target. To inspect the target type, resolve the symlink first with `Link::read()`.

### Creation

```php
// From a path (uses lstat-level checks)
$type = FileType::of('/etc/hosts');

// From a stat mode value
$type = FileType::ofMode($stat['mode']);
```

### Type Checking

```php
$type = FileType::of('/path');

$type->isFile(); // true for regular files
$type->isDir(); // true for directories
$type->isSymLink(); // true for symbolic links
```

### Enum Cases

```php
FileType::RegularFile
FileType::Directory
FileType::Symlink
```

## Metadata

`Metadata` is an immutable snapshot taken via a single `lstat()` call. All properties reflect the filesystem state at the time of creation and do not update if the underlying file changes afterward.

> [!IMPORTANT]
> Because `Metadata` is a point-in-time snapshot, properties may become stale. If you need fresh data, call `Metadata::of()` again.

### Creation

```php
$result = Metadata::of('/etc/hosts');

if ($result->isOk()) {
    $metadata = $result->unwrap();
    IO::println("Type: {}", $metadata->isFile() ? 'file' : 'directory');
}

$fileSize = Metadata::of('/etc/hosts')
    ->map(fn(Metadata $metadata) => $metadata->size());

// Chain into further operations
$isRecent = Metadata::of('/var/log/syslog')
    ->map(fn(Metadata $metadata) => $metadata->modified()->seconds())
    ->map(fn(int $ts) => $ts > time() - 3600);
```

### Properties

```php
$metadata = Metadata::of('/path/to/file.txt')->unwrap();

// Path
$metadata->path();

// File type (returns FileType enum)
$metadata->fileType();

// Convenience type checks
$metadata->isFile();
$metadata->isDir();
$metadata->isSymLink();

// Size
$metadata->size(); // int

// Permissions (mode bits from stat)
$metadata->permissions(); // Permissions

// Timestamps
$metadata->modified(); // SystemTime
$metadata->accessed(); // SystemTime
$metadata->created(); // SystemTime
```

### Reading Permissions from a Path

Since `Permissions` is a pure value object, read permissions via `Metadata`:

```php
$perms = Metadata::of('/path/to/file.txt')
    ->map(fn(Metadata $metadata) => $metadata->permissions());

// With fallback
$perms = Metadata::of('/path/to/file.txt')
    ->map(fn(Metadata $metadata) => $metadata->permissions())
    ->orElse(fn() => Result::ok(Permissions::of(0644)));
```

## Permissions

The `Permissions` class is a pure value object representing file permission mode bits. It does not perform any I/O. To apply permissions to the filesystem, use `File::chmod()`, `Directory::chmod()`, or `$file->setPermissions()`.

### Creation

```php
$perms = Permissions::of(0644);
```

### Checking

```php
$perms = Permissions::of(0755);

$perms->isReadable();   // true (checks 0444 bits)
$perms->isWritable();   // true (checks 0222 bits)
$perms->isExecutable(); // true (checks 0111 bits)

$perms->mode(); // int (raw mode value)
```

### Modification

```php
$perms = Permissions::of(0644);
$execPerms = $perms->withMode(0755); // Returns new Permissions
```

### Application

```php
// On a file path
File::chmod('/path/to/file.txt', Permissions::of(0644))->unwrap();

// On a directory path
Directory::chmod('/path/to/dir', Permissions::of(0755))->unwrap();

// On an open file handle
$file = File::open('/path/to/script.sh')->unwrap();
$file->setPermissions(Permissions::of(0755))->unwrap();
$file->close();

// Scoped pattern
File::withOpen(
    '/path/to/script.sh',
    static fn(File $file) => $file->setPermissions(Permissions::of(0755)),
)
    ->match(
        static fn() => IO::println('Permissions set successfully'),
        static fn(PermissionDenied $e) => IO::eprintln("Failed to set permissions: {}", $e->getMessage()),
    );
```

## Error Handling

All error types extend standard PHP exception classes and follow the project's established pattern for typed errors. The Filesystem module uses dedicated error classes in `Filesystem\Exception\`:

| Error Class | Extends | Description |
|---|---|---|
| `AlreadyExists` | `RuntimeException` | File or directory already exists |
| `CreateFailed` | `RuntimeException` | Failed to create file or directory |
| `DirectoryNotEmpty` | `RuntimeException` | Directory is not empty (for `Directory::remove`) |
| `DirectoryNotFound` | `RuntimeException` | Directory does not exist |
| `FileNotFound` | `RuntimeException` | File does not exist |
| `InvalidFileType` | `RuntimeException` | Path is not the expected type (e.g. directory when file expected) |
| `InvalidMetadata` | `RuntimeException` | `stat()` failed for reasons other than a missing file |
| `InvalidPath` | `InvalidArgumentException` | Path could not be canonicalized |
| `LinkFailed` | `RuntimeException` | Hard link creation failed |
| `PermissionDenied` | `RuntimeException` | Insufficient permissions |
| `PrefixNotFound` | `InvalidArgumentException` | Prefix to strip is not present in the path |
| `ReadFailed` | `RuntimeException` | Read operation failed |
| `RemoveFailed` | `RuntimeException` | File or directory removal failed |
| `RenameFailed` | `RuntimeException` | Rename operation failed |
| `SymlinkFailed` | `RuntimeException` | Symbolic link creation failed |
| `TimestampFailed` | `RuntimeException` | Timestamp modification failed |
| `WriteFailed` | `RuntimeException` | Write operation failed |

### Patterns

#### Imperative (if/else)

```php
$result = File::withOpen(
    '/path/to/file.txt', 
    static fn(File $file): Result => $file->readAll(),
);

if ($result->isOk()) {
    echo $result->unwrap()->toString();
} else {
    echo 'Error: ' . $result->unwrapErr()->getMessage();
}
```

#### Pattern Matching (match)

```php
$content = File::withOpen(
    '/path/to/file.txt', 
    static fn(File $file): Result => $file->readAll(),
)
    ->match(
        static fn(Str $content) => $content->toString(),
        static fn(\Exception $error) => 'Error: ' . $error->getMessage(),
    );
```

#### Monadic Chaining (flatMap, map)

`map` transforms the success value without changing the Result wrapper. `flatMap` chains into another operation that itself returns a Result, flattening the nesting.

```php
// map: transform the Ok value
$lineCount = File::withOpen(
    '/path/to/file.txt', 
    static fn(File $file): Result => $file
        ->readAll()
        ->map(
            static fn(Str $content) => $content
                ->lines()
                ->size(),
        ),
);

// flatMap: chain into another Result-returning operation
$config = File::withOpen(
    '/path/to/config.json', 
    static fn(File $file): Result => $file
        ->readAll()
        ->flatMap(static fn(Str $json) => Json::decode($json)),
);
```

#### Error Recovery (orElse)

`orElse` provides a fallback when the initial operation fails. The callback receives the error and must return a new Result.

```php
// Try primary path, fall back to secondary
$content = File::withOpen(
    '/etc/app/config.local.json', 
    static fn(File $file): Result => $file->readAll(),
)
    ->orElse(
        static fn() => File::withOpen(
            '/etc/app/config.json', 
            static fn(File $file): Result => $file->readAll(),
        ),
    );
```

#### Error Transformation (mapErr)

`mapErr` transforms the error value while leaving Ok values untouched. This is useful for unifying error types or adding context.

```php
$result = File::withOpen(
    '/path/to/file.txt', 
    static fn(File $f): Result => $f->readAll(),
)
    ->mapErr(
        static fn(\Exception $e) => new \RuntimeException(
            'Configuration load failed: ' . $e->getMessage(),
            previous: $e,
        ),
    );
```

#### Combined Pipeline

A complete example combining multiple combinators:

```php
$settings = File::withOpen(
    '/etc/app/settings.json', 
    static fn(File $file): Result => $file
        ->readAll()
        ->flatMap(fn(Str $json) => Json::decode($json)),
)
    ->orElse(
        static fn() => File::withOpen(
            '/etc/app/settings.defaults.json', 
            static fn(File $file): Result => $file
                ->readAll()
                ->flatMap(fn(Str $json) => Json::decode($json)),
    ))
    ->mapErr(
        static fn(\Exception $e) => new \RuntimeException(
            'Failed to load settings: ' . $e->getMessage(),
            previous: $e,
        ),
    )
    ->match(
        fn(array $config) => $config,
        fn(\RuntimeException $e) => throw $e,
    );
```

### Real-World Examples

#### Find recent log files and compute total size

```php
$cutoff = SystemTime::now()->sub(Duration::ofDays(1)); // last 24 hours

$totalSize = Directory::read('/var/log')
    ->map(
        fn(Sequence $entries) => $entries
            ->filter(
                fn(Path $path) => $path->isFile() && $path
                    ->extension()
                    ->match(
                        fn(Str $ext) => $ext->eq('log'), 
                        fn() => false,
                    ),
            )
            ->filter(
               fn(Path $path) => Metadata::of($path)
                    ->match(
                        fn(Metadata $metadata) => $metadata->modified()->gt($cutoff),
                        fn() => false,
                    )
            )
            ->map(
                fn(Path $path) => Metadata::of($path)
                    ->map(fn(Metadata $metadata) => $metadata->size())
                    ->unwrapOr(0),
            )
            ->fold(fn(int $acc, int $size) => $acc + $size, 0),
    )
    ->unwrapOr(0);

IO::println("Recent log: {} bytes", $totalSize);
```

#### Atomic config update with backup

Read existing config, modify it, write back atomically — the original file is untouched if anything fails:

```php
$updated = File::withOpen(
    '/etc/app/config.json', 
    static fn(File $file): Result => $file
        ->readAll()
        ->map(fn(Str $content) => $content->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
        ->map(fn(array $config) => array_merge($config, ['version' => 2]))
        ->flatMap(fn(array $config) => Json::encode($config))
        ->flatMap(fn(string $json) => $file->writeAtomicSync($json)),
);

$updated->match(
    fn() => IO::println('Config updated'),
    fn($e) => IO::eprintln("Update failed (original preserved): {}", $e->getMessage()),
);
```

### Architecture

| | Configuration (immutable) | OS Resource (mutable) |
|---|---|---|
| **Process** | `Command` / `ProcessBuilder` | `Process` |
| **Filesystem** | `Directory`, `Link` (static ops) | `File` (handle-based) |
