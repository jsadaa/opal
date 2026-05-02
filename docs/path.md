# Path

Immutable Unix path type. Wraps path logic and returns `Option` or `Result` where operations can fail, instead of raw string manipulation. Used throughout the [Filesystem](./filesystem.md) and [Process](./process.md) modules.

## Table of Contents

- [Creation](#creation)
- [Path Queries](#path-queries)
- [Path Components](#path-components)
- [Path Manipulation](#path-manipulation)
- [Canonicalization](#canonicalization)
- [String Conversion](#string-conversion)
- [Type Safety](#type-safety)

## Creation

### From a String

Creates a new Path instance from a plain string or a `Str` object.

```php
$path = Path::of('/home/user/project/src/main.php');

$str = Str::of('/var/log/app.log');
$path = Path::of($str);
```

## Path Queries

### Exists

Checks whether the path exists on the filesystem. This covers both files and directories.

```php
$path = Path::of('/etc/hosts');
$exists = $path->exists(); // true (on most Unix systems)

$path = Path::of('/nonexistent');
$exists = $path->exists(); // false
```

### Is File

Checks whether the path points to a regular file. Returns false for directories, symbolic links, and non-existent paths.

```php
$path = Path::of('/etc/hosts');
$isFile = $path->isFile(); // true

$path = Path::of('/etc');
$isFile = $path->isFile(); // false
```

### Is Directory

Checks whether the path points to a directory.

```php
$path = Path::of('/etc');
$isDir = $path->isDir(); // true

$path = Path::of('/etc/hosts');
$isDir = $path->isDir(); // false
```

### Is Symbolic Link

Checks whether the path points to a symbolic link.

```php
$path = Path::of('/usr/bin/python');
$isSymLink = $path->isSymLink(); // true if it's a symlink
```

### Is Absolute

Checks whether the path is absolute. On Unix systems, an absolute path starts with `/`.

```php
$path = Path::of('/home/user');
$isAbsolute = $path->isAbsolute(); // true

$path = Path::of('src/main.php');
$isAbsolute = $path->isAbsolute(); // false
```

### Is Relative

Checks whether the path is relative. This is the opposite of `isAbsolute()`.

```php
$path = Path::of('src/main.php');
$isRelative = $path->isRelative(); // true

$path = Path::of('/home/user');
$isRelative = $path->isRelative(); // false
```

## Path Components

### File Name

Returns the final component of the path (the file or directory name) as an `Option<Str>`.

```php
$path = Path::of('/home/user/document.txt');
$name = $path->fileName(); // Option::some(Str::of('document.txt'))

$path = Path::of('/');
$name = $path->fileName(); // Option::some(Str::of('/'))
```

### File Stem

Returns the file name without its extension as an `Option<Str>`.

```php
$path = Path::of('/home/user/document.txt');
$stem = $path->fileStem(); // Option::some(Str::of('document'))

$path = Path::of('/home/user/archive.tar.gz');
$stem = $path->fileStem(); // Option::some(Str::of('archive.tar'))
```

### Extension

Returns the file extension (without the leading dot) as an `Option<Str>`.

```php
$path = Path::of('/home/user/document.txt');
$ext = $path->extension(); // Option::some(Str::of('txt'))

$path = Path::of('/home/user/Makefile');
$ext = $path->extension(); // Option::none()
```

### Parent

Returns the parent directory of the path as an `Option<Path>`. Returns None if the path has no parent (e.g. root or a bare filename).

```php
$path = Path::of('/home/user/document.txt');
$parent = $path->parent(); // Option::some(Path::of('/home/user'))

$path = Path::of('/');
$parent = $path->parent(); // Option::none()
```

### Ancestors

Returns a Sequence of all ancestor directories, from the immediate parent up to the root. The last element is always `Option::none()` to indicate the end of the hierarchy.

```php
$path = Path::of('/home/user/project');
$ancestors = $path->ancestors();
// Sequence [
//   Option::some(Path::of('/home/user')),
//   Option::some(Path::of('/home')),
//   Option::some(Path::of('/')),
//   Option::none()
// ]
```

## Path Manipulation

### Join

Joins another path onto this path. If the provided path is absolute, it replaces the current path entirely. If it is relative, it is appended with a directory separator.

```php
$base = Path::of('/home/user');
$full = $base->join(Path::of('documents/file.txt'));
// Path::of('/home/user/documents/file.txt')

// Absolute paths replace the base
$full = $base->join(Path::of('/etc/hosts'));
// Path::of('/etc/hosts')
```

### Starts With

Checks whether the path starts with the given prefix string.

```php
$path = Path::of('/home/user/project');
$path->startsWith('/home'); // true
$path->startsWith('/etc');  // false
```

### Ends With

Checks whether the path ends with the given suffix string.

```php
$path = Path::of('/home/user/document.txt');
$path->endsWith('.txt');      // true
$path->endsWith('document');  // false
```

### Strip Prefix

Removes the given prefix from the path. Comparison is component-wise: `/usr/loc` is not a prefix of `/usr/local`. The empty prefix matches any path. The returned path has no leading separator, even when the input was absolute. Returns a `Result` containing the stripped path or an error if the prefix is not found.

```php
$path = Path::of('/home/user/project/src');
$stripped = $path->stripPrefix('/home/user');
// Result::ok(Path::of('project/src'))

$path = Path::of('/home/user/project');
$stripped = $path->stripPrefix('/etc');
// Result::err(PrefixNotFound)
```

## Canonicalization

### Canonicalize

Resolves all symbolic links, `.` and `..` references, and extra slashes. The path must exist on the filesystem for canonicalization to succeed. Returns a `Result` containing the canonicalized path or an error.

```php
$path = Path::of('/home/user/../user/./project');
$canonical = $path->canonicalize();
// Result::ok(Path::of('/home/user/project'))

$path = Path::of('/nonexistent/path');
$canonical = $path->canonicalize();
// Result::err(InvalidPath)
```

## String Conversion

### To String

Returns the raw string representation of the path.

```php
$path = Path::of('/home/user/project');
$str = $path->toString(); // '/home/user/project'

// Path also implements __toString
echo $path; // '/home/user/project'
```

### To Str

Returns the path as an Opal `Str` object for further string manipulation.

```php
$path = Path::of('/home/user/project');
$str = $path->toStr(); // Str::of('/home/user/project')
```

## Composition

```php
// Option chaining: extract and transform
$ext = Path::of('/home/user/file.txt')
    ->extension()
    ->map(fn(Str $e) => $e->toString()); // Option::some('txt')

// Result chaining: canonicalize then join
$canonical = Path::of('/tmp')
    ->canonicalize()
    ->map(fn(Path $path) => $path->join(Path::of('data')));
// Result::ok(Path::of('/private/tmp/data')) on macOS
```
