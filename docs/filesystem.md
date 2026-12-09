# Filesystem

Files, directories, links and metadata, on Unix only. Every operation that can fail returns a `Result`, every path argument accepts `string` or [`Path`](./path.md), and the errors live in `Opal\Filesystem\Exception`.

`File` wraps an open OS handle and is mutable, like `Process`; [design.md](./design.md#the-exception-mutable-handles-for-os-resources) explains why. `Directory` and `Link` only have static methods. `Metadata`, `Permissions` and `FileTimes` are immutable values.

## File

### Open and close

| Method                                                                                 | Returns                                                         | Notes                                                                                                                 |
| -------------------------------------------------------------------------------------- | --------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `File::open($path, OpenMode $mode = OpenMode::Read)`                                   | `Result<File, FileNotFound\|InvalidFileType\|PermissionDenied>` | Existing regular file, read-only by default: a write returns `Err(WriteFailed)`. Pass `OpenMode::ReadWrite` to write. |
| `File::create($path)`                                                                  | `Result<File, AlreadyExists\|CreateFailed>`                     | New empty file, open for reading and writing. The parent directory must exist.                                        |
| `File::withOpen($path, callable(File): Result<T, E>, OpenMode $mode = OpenMode::Read)` | `Result<T, FileNotFound\|InvalidFileType\|PermissionDenied\|E>` | Opens, runs the callback, closes.                                                                                     |
| `File::withCreate($path, callable(File): Result<T, E>)`                                | `Result<T, AlreadyExists\|CreateFailed\|E>`                     | Same with `create()`.                                                                                                 |
| `close()`                                                                              | `void`                                                          | Safe to call twice. The destructor closes a forgotten handle.                                                         |

Prefer `withOpen()` and `withCreate()`: the handle is closed even if the callback throws, and the callback's `Result` comes back as is instead of nested in another one.

### Read

| Method                 | Returns                             | Notes                                                                                                      |
| ---------------------- | ----------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `readAll()`            | `Result<Str, ReadFailed>`           | From the start; leaves the position at the end.                                                            |
| `readLine()`           | `Result<Option<Str>, ReadFailed>`   | From the current position, line break included. `None` at the end of the file.                             |
| `readChunk(int $size)` | `Result<Str, ReadFailed>`           | Up to `$size` bytes from the current position; fewer near the end, `''` past it.                           |
| `bytes()`              | `Result<Sequence<int>, ReadFailed>` | The whole file as byte values, 0 to 255. Holds everything in memory: prefer `readChunk()` for large files. |

### Write

Writing needs a handle opened with `OpenMode::ReadWrite` or from `create()`.

| Method                               | Returns                     | Notes                                                                                                                  |
| ------------------------------------ | --------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `write(string\|Str $data)`           | `Result<int, WriteFailed>`  | At the current position. Returns the number of bytes written.                                                          |
| `append(string\|Str $data)`          | `Result<int, WriteFailed>`  | At the end of the file, and stays there.                                                                               |
| `writeAtomic(string\|Str $data)`     | `Result<Unit, WriteFailed>` | Replaces the content through a temporary file and a rename: a reader sees the old content or the new one, never a mix. |
| `writeAtomicSync(string\|Str $data)` | `Result<Unit, WriteFailed>` | Same, plus `fsync()` before the rename, so the content survives a crash or a power loss.                               |
| `flush()`                            | `Result<Unit, WriteFailed>` | Pushes PHP's buffer to the OS.                                                                                         |

After `writeAtomic()`, the file keeps the permission bits of the original but belongs to the current user, and the handle points to the new file. PHP cannot `fsync()` a directory: after `writeAtomicSync()`, the rename itself is as durable as the filesystem's journal makes it.

### Position and metadata

| Method                           | Returns                                           | Notes                                                                                                                   |
| -------------------------------- | ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `seek(int $offset)`              | `Result<Unit, ReadFailed>`                        | Bytes from the start.                                                                                                   |
| `rewind()`                       | `Result<Unit, ReadFailed>`                        |                                                                                                                         |
| `path()`                         | `Path`                                            |                                                                                                                         |
| `size()`                         | `Result<int, ReadFailed>`                         | Bytes, from the open handle (`fstat()`).                                                                                |
| `metadata()`                     | `Result<Metadata, FileNotFound\|InvalidMetadata>` |                                                                                                                         |
| `setPermissions(Permissions $p)` | `Result<Unit, PermissionDenied>`                  |                                                                                                                         |
| `setModified(SystemTime $t)`     | `Result<Unit, TimestampFailed>`                   |                                                                                                                         |
| `setTimes(FileTimes $t)`         | `Result<Unit, TimestampFailed>`                   | Applies the access and modification times that are set, to the second, and keeps the others. Ignores the creation time. |

### Without a handle

| Method                                         | Returns                                                                       | Notes                                                                               |
| ---------------------------------------------- | ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `File::readString($path)`                      | `Result<Str, FileNotFound\|InvalidFileType\|ReadFailed>`                      | The whole content.                                                                  |
| `File::writeString($path, string\|Str $data)`  | `Result<Unit, WriteFailed>`                                                   | Creates the file or replaces its content.                                           |
| `File::appendString($path, string\|Str $data)` | `Result<Unit, WriteFailed>`                                                   | Creates the file if needed.                                                         |
| `File::copy($source, $destination)`            | `Result<Unit, FileNotFound\|InvalidFileType\|WriteFailed>`                    | Streams with `copy()`. Overwrites `$destination`.                                   |
| `File::rename($source, $dest)`                 | `Result<Unit, InvalidFileType\|FileNotFound\|RenameFailed\|PermissionDenied>` | Moves a regular file, or a symlink to one (the link itself). Replaces `$dest`.      |
| `File::remove($path)`                          | `Result<Unit, RemoveFailed\|PermissionDenied\|InvalidFileType\|FileNotFound>` | Regular files, or a symlink to one: only the link goes. Deletes for good, no trash. |
| `File::chmod($path, Permissions $p)`           | `Result<Unit, PermissionDenied>`                                              |                                                                                     |

## Directory

| Method                                        | Returns                                                                             | Notes                                                                                                                                                         |
| --------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Directory::create($path)`                    | `Result<Unit, CreateFailed\|AlreadyExists>`                                         | Mode 0777 minus the umask. The parent must exist.                                                                                                             |
| `Directory::createAll($path)`                 | `Result<Unit, CreateFailed>`                                                        | Like `mkdir -p`. After an error, some parents may exist.                                                                                                      |
| `Directory::read($path)`                      | `Result<Sequence<Path>, DirectoryNotFound\|ReadFailed\|InvalidFileType>`            | Without `.` and `..`.                                                                                                                                         |
| `Directory::remove($path)`                    | `Result<Unit, RemoveFailed\|DirectoryNotEmpty\|DirectoryNotFound\|InvalidFileType>` | Empty directories only.                                                                                                                                       |
| `Directory::removeAll($path)`                 | `Result<Unit, DirectoryNotFound\|RemoveFailed\|InvalidFileType>`                    | Like `rm -rf`, with no undo. Symlinks are removed, never followed; if `$path` is a symlink, only the link goes. After an error, part of the tree may be gone. |
| `Directory::rename(Path $source, Path $dest)` | `Result<Unit, InvalidFileType\|DirectoryNotFound\|RenameFailed\|PermissionDenied>`  | `$source` must be readable, `$dest` must not exist. Falls back to `mv` when `rename()` fails across filesystems. Takes `Path` only.                           |
| `Directory::chmod($path, Permissions $p)`     | `Result<Unit, PermissionDenied>`                                                    |                                                                                                                                                               |

## Link

| Method                       | Returns                                                 | Notes                                                                                                                                                                                                                        |
| ---------------------------- | ------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Link::hard($source, $dest)` | `Result<Unit, FileNotFound\|AlreadyExists\|LinkFailed>` | Same filesystem only. Linux refuses directories. `$dest` must not exist, even as a broken link.                                                                                                                              |
| `Link::sym($source, $dest)`  | `Result<Unit, SymlinkFailed\|AlreadyExists>`            | `$dest` points to `$source`, stored as is: a relative `$source` resolves from the directory of `$dest` and need not exist. `$dest` must not exist, even as a broken link. Can cross filesystems; breaks if the target moves. |
| `Link::read($path)`          | `Result<Path, InvalidFileType\|ReadFailed>`             | The target, without following further links.                                                                                                                                                                                 |

## Metadata

`Metadata::of()` takes one `lstat()` snapshot: it describes a symlink itself, not its target, and never refreshes. Call `of()` again for fresh values.

| Method                               | Returns                                           | Notes                                                                   |
| ------------------------------------ | ------------------------------------------------- | ----------------------------------------------------------------------- |
| `Metadata::of($path)`                | `Result<Metadata, FileNotFound\|InvalidMetadata>` |                                                                         |
| `path()`                             | `Path`                                            |                                                                         |
| `fileType()`                         | `FileType`                                        |                                                                         |
| `isFile()`, `isDir()`, `isSymLink()` | `bool`                                            |                                                                         |
| `size()`                             | `int`                                             | Bytes. A symlink's own size; for a directory, depends on the platform.  |
| `permissions()`                      | `Permissions`                                     | Permission bits only.                                                   |
| `modified()`, `accessed()`           | `SystemTime`                                      | `accessed()` may lag on a filesystem mounted with `noatime`.            |
| `created()`                          | `SystemTime`                                      | On Linux, usually the inode change time (ctime), not the creation time. |

## FileType

An enum: `RegularFile`, `Directory`, `Symlink`, and `Other` for FIFOs, sockets and devices. `Metadata::fileType()` returns it; a symlink is `Symlink` whatever its target.

| Method                               | Returns    | Notes                 |
| ------------------------------------ | ---------- | --------------------- |
| `FileType::ofMode(int $mode)`        | `FileType` | From a `stat()` mode. |
| `isFile()`, `isDir()`, `isSymLink()` | `bool`     |                       |

## Permissions

Mode bits such as `0644` or `0755`, with no I/O: apply them with `File::chmod()`, `Directory::chmod()` or `File::setPermissions()`.

| Method                                           | Returns       | Notes                                                                          |
| ------------------------------------------------ | ------------- | ------------------------------------------------------------------------------ |
| `Permissions::of(int $mode = 0644)`              | `Permissions` |                                                                                |
| `mode()`                                         | `int`         |                                                                                |
| `withMode(int $mode)`                            | `Permissions` |                                                                                |
| `isReadable()`, `isWritable()`, `isExecutable()` | `bool`        | True if any of the owner, group or other bits is set (`0444`, `0222`, `0111`). |

## FileTimes

Timestamps for `File::setTimes()`. Each `with*()` returns a new instance.

| Method                                                       | Returns              | Notes                                                              |
| ------------------------------------------------------------ | -------------------- | ------------------------------------------------------------------ |
| `FileTimes::new()`                                           | `FileTimes`          | No time set: `setTimes()` changes nothing.                         |
| `withAccessed(SystemTime $t)`, `withModified(SystemTime $t)` | `FileTimes`          |                                                                    |
| `withCreated(SystemTime $t)`                                 | `FileTimes`          | Kept, but `setTimes()` ignores it: PHP cannot set a creation time. |
| `accessed()`, `modified()`, `created()`                      | `Option<SystemTime>` |                                                                    |

## Examples

Read and decode a config file:

```php
use Opal\Filesystem\File;
use Opal\Json\Json;

$config = File::readString('/etc/app/config.json')
    ->flatMap(Json::decode(...)); // Result<mixed, FileNotFound|InvalidFileType|ReadFailed|JsonDecodingError>
```

Update it in place: if a step fails, the file is left untouched:

```php
use Opal\Filesystem\OpenMode;
use Opal\Result\Result;

$updated = File::withOpen(
    '/etc/app/config.json',
    fn(File $file): Result => $file
        ->readAll()
        ->flatMap(Json::decode(...))
        ->map(fn(array $config) => [...$config, 'version' => 2])
        ->flatMap(Json::encode(...))
        ->flatMap(fn(string $json) => $file->writeAtomicSync($json)),
    OpenMode::ReadWrite,
);
```

Install an executable script:

```php
use Opal\Filesystem\Permissions;

File::writeString('/usr/local/bin/backup', $script)
    ->flatMap(fn() => File::chmod('/usr/local/bin/backup', Permissions::of(0755)));
```

Hash a large file by chunks:

```php
$file = File::open('/backups/db.tar')->unwrap();
$hash = hash_init('sha256');

while (true) {
    $chunk = $file->readChunk(65536)->unwrap();

    if ($chunk->isEmpty()) {
        break;
    }

    hash_update($hash, $chunk->toString());
}

$file->close();
```

Add up the size of the `.log` files of a directory:

```php
use Opal\Collection\Sequence;
use Opal\Filesystem\Directory;
use Opal\Filesystem\Metadata;
use Opal\Filesystem\Path;
use Opal\Type\Str;

$bytes = Directory::read('/var/log')
    ->map(fn(Sequence $entries) => $entries
        ->filter(fn(Path $p) => $p->isFile() && $p->extension()->isSomeAnd(fn(Str $e) => $e->eq('log')))
        ->filterMap(fn(Path $p) => Metadata::of($p)->toOption())
        ->fold(fn(int $sum, Metadata $m) => $sum + $m->size(), 0))
    ->unwrapOr(0);
```

Tell an expected failure from the others:

```php
use Opal\Filesystem\Exception\DirectoryNotEmpty;

$removed = Directory::remove('/srv/uploads/tmp');

if ($removed->isErrAnd(fn(\Throwable $e) => $e instanceof DirectoryNotEmpty)) {
    // still in use: try again later
}
```
