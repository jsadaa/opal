# Path

`Path` is an immutable Unix path. It returns an `Option` or a `Result` where plain string handling would return `''`, `'.'` or `false`. The [Filesystem](./filesystem.md) and [Process](./process.md) modules accept it wherever they take a path. `Path` is `Stringable`.

## Build and convert

| Method                                | Returns                        | Notes                                                                                                                        |
| ------------------------------------- | ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------- |
| `Path::from(string\|Str\|Path $path)` | `Path`                         | A `Path` comes back as is.                                                                                                   |
| `join(string\|Path $other)`           | `Path`                         | Appends a relative `$other`; an absolute `$other` replaces the path.                                                         |
| `canonicalize()`                      | `Result<Path, InvalidPath>`    | Resolves symlinks, `.`, `..` and repeated slashes with `realpath()`. The path must exist.                                    |
| `stripPrefix(string\|Path $prefix)`   | `Result<Path, PrefixNotFound>` | Compares whole components: `/usr/loc` is not a prefix of `/usr/local`. `''` matches any path. The result has no leading `/`. |
| `toString()`                          | `string`                       |                                                                                                                              |
| `toStr()`                             | `Str`                          |                                                                                                                              |

## Components

| Method                             | Returns                  | Notes                                                                                                                                                               |
| ---------------------------------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `fileName()`                       | `Option<Str>`            | Last component. `None` for `/`.                                                                                                                                     |
| `fileStem()`                       | `Option<Str>`            | File name without its last extension: `archive.tar.gz` gives `archive.tar`.                                                                                         |
| `extension()`                      | `Option<Str>`            | Without the dot. `None` for `Makefile`.                                                                                                                             |
| `parent()`                         | `Option<Path>`           | `None` for `/` and for a bare name such as `file.txt`.                                                                                                              |
| `ancestors()`                      | `Sequence<Option<Path>>` | From the parent up to `/`, always ending with `None`.                                                                                                               |
| `startsWith(string\|Path $prefix)` | `bool`                   | Compares whole components, like `stripPrefix()`: `/usr/local` starts with `/usr`, not with `/us`.                                                                   |
| `endsWith(string\|Path $suffix)`   | `bool`                   | Compares whole components: `/usr/local/bin` ends with `local/bin`, not with `in`. An absolute `$suffix` must be the whole path. For a file type, use `extension()`. |
| `isAbsolute()`, `isRelative()`     | `bool`                   | Absolute means starting with `/`.                                                                                                                                   |

## Filesystem checks

These look at the disk each time they are called.

| Method        | Returns | Notes                           |
| ------------- | ------- | ------------------------------- |
| `exists()`    | `bool`  | File or directory.              |
| `isFile()`    | `bool`  | Regular file. Follows symlinks. |
| `isDir()`     | `bool`  | Directory. Follows symlinks.    |
| `isSymLink()` | `bool`  |                                 |

## Examples

```php
use Opal\Filesystem\Path;

$path = Path::from('/home/alice/archive.tar.gz');

$path->fileName();  // Some(Str('archive.tar.gz'))
$path->fileStem();  // Some(Str('archive.tar'))
$path->extension(); // Some(Str('gz'))
$path->parent();    // Some(Path('/home/alice'))

$path->stripPrefix('/home');     // Ok(Path('alice/archive.tar.gz'))
$path->stripPrefix('/home/ali'); // Err(PrefixNotFound)
```

Build a path under a resolved base:

```php
$data = Path::from('/tmp')
    ->canonicalize()                                // Ok(Path('/private/tmp')) on macOS
    ->map(fn(Path $base) => $base->join(Path::from('data')));

Path::from('/srv/app')->join(Path::from('/etc/hosts')); // Path('/etc/hosts')
```

Walk up the tree:

```php
Path::from('/home/alice/project')->ancestors();
// Sequence [Some(Path('/home/alice')), Some(Path('/home')), Some(Path('/')), None]
```
