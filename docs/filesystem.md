# Filesystem Module

The Filesystem module provides types and operations for safely handling files, directories, links, and filesystem metadata. Each class represents a concrete concept: `File` wraps an OS handle for streaming operations, `Directory` manages directory operations, `Link` handles hard and symbolic links, `Metadata` provides point-in-time snapshots, and `Permissions` is a pure value object for mode bits.

All potentially failing operations return `Result` types, enabling monadic composition with `flatMap`, `map`, `orElse`, and `mapErr`.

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
// Imperative style
$result = File::open('/etc/hosts');

if ($result->isOk()) {
    $file = $result->unwrap();
    $content = $file->readAll()->unwrap();
    echo $content->toString();
    $file->close();
}

// Using a Path object
$path = Path::of('/etc/hosts');
$file = File::open($path)->unwrap();
```

#### Create

Creates a new empty file for reading and writing. The parent directory must exist. Fails with `AlreadyExists` if the file already exists (exclusive create).

```php
$result = File::create('/path/to/file.txt');

if ($result->isOk()) {
    $file = $result->unwrap();
    $file->write('Hello, world!')->unwrap();
    $file->close();
}
```

### Scoped Patterns

#### With Open

Opens a file, passes it to a callback, and closes it automatically. The callback must return a `Result`. This is the recommended pattern for short-lived file operations because it guarantees cleanup and avoids double-wrapping (`Result<Result<...>>`).

```php
// Read and transform in one expression
$upper = File::withOpen('/path/to/data.txt', fn(File $f): Result =>
    $f->readAll()->map(fn(Str $c) => $c->toUppercase()->toString())
);

// Open -> read -> parse JSON via flatMap
$config = File::withOpen('/path/to/config.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $c) => $c->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
);
```

#### With Create

Creates a file, passes it to a callback, and closes it automatically. The callback must return a `Result`. Fails if the file already exists.

```php
$result = File::withCreate('/path/to/output.txt', fn(File $f): Result =>
    $f->write('Hello, world!')
);
```

### Reading Operations

#### Read All

Reads the entire file content from the beginning. Rewinds to the start, reads everything, then leaves the position at EOF.

```php
$file = File::open('/path/to/data.txt')->unwrap();
$content = $file->readAll()->unwrap();
echo $content->toString();
$file->close();
```

Chaining open and read into a transformation:

```php
// Open -> read -> transform content
$lineCount = File::withOpen('/path/to/data.txt', fn(File $f): Result =>
    $f->readAll()->map(fn(Str $c) => $c->lines()->size())
);

// Open -> read -> parse JSON via flatMap
$config = File::withOpen('/path/to/config.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $c) => $c->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
);
```

#### Read Line

Reads a single line from the current position. Returns `Option::none()` when EOF is reached.

```php
$file = File::open('/path/to/data.txt')->unwrap();

while (true) {
    $line = $file->readLine()->unwrap();

    if ($line->isNone()) {
        break; // EOF
    }

    echo $line->unwrap()->toString();
}

$file->close();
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
$file = File::open('/path/to/image.jpg')->unwrap();
$bytes = $file->bytes()->unwrap();

// Check JPEG file signature
$first = $bytes->get(0)->unwrap();
$second = $bytes->get(1)->unwrap();

if ($first === 0xFF && $second === 0xD8) {
    echo 'This is a JPEG image';
}

$file->close();
```

If you need `Integer` wrappers for interoperability with APIs expecting them, map over the sequence:

```php
$integers = $file->bytes()
    ->map(fn(Sequence $seq) => $seq->map(fn(int $b) => Integer::of($b)));
```

### Writing Operations

#### Write

Writes data at the current position. Accepts both `string` and `Str` values. Returns the number of bytes written as `Result<int, WriteFailed>`.

```php
$file = File::create('/path/to/output.txt')->unwrap();
$bytesWritten = $file->write('Hello, world!')->unwrap();
echo $bytesWritten; // 13

// Also accepts Str objects
$file->write(Str::of('more data'))->unwrap();

$file->close();
```

#### Append

Seeks to end of file, then writes data. Returns the number of bytes written as `Result<int, WriteFailed>`.

```php
$file = File::open('/var/log/app.log')->unwrap();
$file->append(date('Y-m-d H:i:s') . " Application started\n")->unwrap();
$file->close();
```

#### Write Atomic

> [!IMPORTANT]
> Provides atomicity via temp-file + rename. Either the entire write succeeds or the original file remains unchanged. The handle is reopened after the rename.

```php
$file = File::open('/path/to/config.json')->unwrap();

$config = ['database' => ['host' => 'localhost']];
$json = Json::encode($config, JSON_PRETTY_PRINT)->unwrap();

// Write atomically with fsync for durability
$file->writeAtomic($json, sync: true)->unwrap();
$file->close();
```

#### Flush

Flushes buffered data to the OS.

```php
$file = File::create('/path/to/output.txt')->unwrap();
$file->write('important data')->unwrap();
$file->flush()->unwrap();
$file->close();
```

### Navigation

#### Seek

Seeks to a specific byte offset from the beginning.

```php
$file = File::open('/path/to/data.bin')->unwrap();
$file->seek(100)->unwrap(); // Jump to byte 100
$chunk = $file->readChunk(16)->unwrap(); // Read 16 bytes from that position
$file->close();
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
echo $file->path()->toString(); // /etc/hosts
$file->close();
```

#### Size

Gets the file size using the open handle (via `fstat`).

```php
$file = File::open('/path/to/document.pdf')->unwrap();
$size = $file->size()->unwrap();
echo 'File size: ' . $size . ' bytes';
$file->close();
```

#### Metadata

Gets a metadata snapshot for this file. See the [Metadata](#metadata) section for details on the returned object.

```php
$file = File::open('/path/to/document.txt')->unwrap();
$metadata = $file->metadata()->unwrap();

if ($metadata->isFile()) {
    echo 'Size: ' . $metadata->size() . ' bytes';
}

$file->close();
```

Chaining metadata retrieval:

```php
$sizeInKb = File::withOpen('/path/to/doc.txt', fn(File $f): Result =>
    $f->metadata()->map(fn(Metadata $m) => $m->size() / 1024)
);
```

#### Set Permissions

Applies permissions to this file.

```php
$file = File::open('/path/to/script.sh')->unwrap();
$file->setPermissions(Permissions::of(0755))->unwrap();
$file->close();
```

#### Set Modified

Sets the last modification time.

```php
$file = File::open('/path/to/document.txt')->unwrap();
$file->setModified(SystemTime::now())->unwrap();
$file->close();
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

$file = File::open('/path/to/document.txt')->unwrap();
$file->setTimes($times)->unwrap();
$file->close();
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
$content = File::readString('/path/to/file.txt');
// Result<Str, FileNotFound|InvalidFileType|ReadFailed>

$text = File::readString('/etc/hosts')->unwrapOr(Str::of(''));
```

#### Write String

Writes a string to a file, replacing any existing content. Does not require an open file handle.

```php
File::writeString('/path/to/output.txt', 'Hello, world!')->unwrap();

// Also accepts Str objects
File::writeString('/path/to/output.txt', Str::of('Hello'))->unwrap();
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
        echo 'Directory is not empty';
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
$entries = Directory::read('/var/log')->unwrap();

$entries->forEach(static function (Path $entry) {
    $name = $entry->fileName()->unwrapOr(Str::of('[No Name]'));

    if ($entry->isFile()) {
        echo "File: $name\n";
    } elseif ($entry->isDir()) {
        echo "Directory: $name\n";
    }
});

// Filter for .log files
$logFiles = $entries->filter(
    static fn(Path $entry) => $entry->isFile() && $entry->extension()->match(
        fn($ext) => $ext->toString() === 'log',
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
echo 'Points to: ' . $target->toString();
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
$modifiedEpoch = $times->modified()
    ->map(fn(SystemTime $t) => $t->seconds());

$modifiedEpoch->match(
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

$type->isFile();    // true for regular files
$type->isDir();     // true for directories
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
    echo 'Type: ' . ($metadata->isFile() ? 'file' : 'directory');
}
```

Monadic style:

```php
$fileSize = Metadata::of('/etc/hosts')
    ->map(fn(Metadata $m) => $m->size());

// Chain into further operations
$isRecent = Metadata::of('/var/log/syslog')
    ->map(fn(Metadata $m) => $m->modified()->seconds())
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
$metadata->modified();  // SystemTime
$metadata->accessed();  // SystemTime
$metadata->created();   // SystemTime (ctime on Unix)
```

### Reading Permissions from a Path

Since `Permissions` is a pure value object, read permissions via `Metadata`:

```php
$perms = Metadata::of('/path/to/file.txt')
    ->map(fn(Metadata $m) => $m->permissions());

// With fallback
$perms = Metadata::of('/path/to/file.txt')
    ->map(fn(Metadata $m) => $m->permissions())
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
```

## Error Handling

All potentially failing operations return `Result` types. The error types reside in the `Exception/` namespace:

| Error | When |
|---|---|
| `AlreadyExists` | File/directory already exists |
| `CreateFailed` | Failed to create file/directory |
| `DirectoryNotEmpty` | Directory is not empty (for `Directory::remove`) |
| `DirectoryNotFound` | Directory does not exist |
| `FileNotFound` | File does not exist |
| `InvalidFileType` | Path is not the expected type (e.g., directory when file expected) |
| `InvalidMetadata` | `stat()` failed for reasons other than missing file |
| `LinkFailed` | Hard link creation failed |
| `PermissionDenied` | Insufficient permissions |
| `ReadFailed` | Read operation failed |
| `RemoveFailed` | File/directory removal failed |
| `RenameFailed` | Rename operation failed |
| `SymlinkFailed` | Symbolic link creation failed |
| `TimestampFailed` | Timestamp modification failed |
| `WriteFailed` | Write operation failed |

### Patterns

#### Imperative (if/else)

```php
$result = File::withOpen('/path/to/file.txt', fn(File $f): Result => $f->readAll());

if ($result->isOk()) {
    echo $result->unwrap()->toString();
} else {
    echo 'Error: ' . $result->unwrapErr()->getMessage();
}
```

#### Pattern Matching (match)

```php
$content = File::withOpen('/path/to/file.txt', fn(File $f): Result => $f->readAll())
    ->match(
        fn(Str $content) => $content->toString(),
        fn(\Exception $error) => 'Error: ' . $error->getMessage(),
    );
```

#### Monadic Chaining (flatMap, map)

`map` transforms the success value without changing the Result wrapper. `flatMap` chains into another operation that itself returns a Result, flattening the nesting.

```php
// map: transform the Ok value
$lineCount = File::withOpen('/path/to/file.txt', fn(File $f): Result =>
    $f->readAll()->map(fn(Str $content) => $content->lines()->size())
);

// flatMap: chain into another Result-returning operation
$config = File::withOpen('/path/to/config.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $content) => $content->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
);
```

#### Error Recovery (orElse)

`orElse` provides a fallback when the initial operation fails. The callback receives the error and must return a new Result.

```php
// Try primary path, fall back to secondary
$content = File::withOpen('/etc/app/config.local.json', fn(File $f): Result => $f->readAll())
    ->orElse(fn() => File::withOpen('/etc/app/config.json', fn(File $f): Result => $f->readAll()));
```

#### Error Transformation (mapErr)

`mapErr` transforms the error value while leaving Ok values untouched. This is useful for unifying error types or adding context.

```php
$result = File::withOpen('/path/to/file.txt', fn(File $f): Result => $f->readAll())
    ->mapErr(fn(\Exception $e) => new \RuntimeException(
        'Configuration load failed: ' . $e->getMessage(),
        previous: $e,
    ));
```

#### Combined Pipeline

A complete example combining multiple combinators:

```php
$settings = File::withOpen('/etc/app/settings.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $content) => $content->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
)
    ->orElse(fn() => File::withOpen('/etc/app/settings.defaults.json', fn(File $f): Result =>
        $f->readAll()
            ->map(fn(Str $content) => $content->toString())
            ->flatMap(fn(string $json) => Json::decode($json))
    ))
    ->mapErr(fn(\Exception $e) => new \RuntimeException(
        'Failed to load settings: ' . $e->getMessage(),
        previous: $e,
    ))
    ->match(
        fn(array $config) => $config,
        fn(\RuntimeException $e) => throw $e,
    );
```

### Architecture

| | Configuration (immutable) | OS Resource (mutable) |
|---|---|---|
| **Process** | `Command` / `ProcessBuilder` | `Process` |
| **Filesystem** | `Directory`, `Link` (static ops) | `File` (handle-based) |
