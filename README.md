# Opal

**Option, Result, immutable collections and Result-based wrappers for PHP's filesystem, process and I/O functions.**

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.6+](https://img.shields.io/badge/PHP-8.6%2B-8892BF.svg)](https://www.php.net/)
[![Psalm Level 1](https://img.shields.io/badge/Psalm-Level%201-brightgreen.svg)](https://psalm.dev/)

> [!IMPORTANT]
> Opal is a small personal project: I wrote it for my own needs and to try things out in PHP. It's public but not released yet, and it will keep evolving. In v0.x any minor release may break the API, so pin an exact version and report rough edges on [GitHub Issues](https://github.com/jsadaa/opal/issues). See [Stability](./docs/stability.md).

PHP reports failure with `null`, `false`, exceptions or error codes, sometimes all in the same API. Opal uses two types instead: `Option` for a value that may be missing, `Result` for an operation that may fail.

```php
// Before
$config = ['port' => 3000, 'debug' => false];
$content = @file_get_contents($path);

if ($content !== false) {
    try {
        $config = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        // keep the defaults
    }
}

// After
$config = File::readString($path)
    ->flatMap(Json::decode(...))
    ->unwrapOr(['port' => 3000, 'debug' => false]);
```

## Installation

Opal is not on Packagist yet and has no release. Install it from GitHub:

```bash
composer config repositories.opal vcs https://github.com/jsadaa/opal
composer require opal/opal-std:dev-main
```

## Quick start

Errors are values: each step may fail, the first error stops the chain.

```php
use Opal\Io\IO;
use Opal\Result\Result;
use Opal\Type\Str;

Str::from($input)
    ->parseInt() // Result<int, ParseError>
    ->flatMap(fn(int $n) => $n > 0 && $n <= 65535
        ? Result::ok($n)
        : Result::err(new \RangeException('Port must be between 1 and 65535')),
    )
    ->map(fn(int $port) => "http://localhost:{$port}")
    ->match(
        fn(string $url) => IO::println('Listening on {}', $url),
        fn(\Throwable $error) => IO::eprintln('Invalid port: {}', $error->getMessage()),
    );
```

Absence is explicit: no `null`, no out-of-bounds index.

```php
use Opal\Collection\Sequence;
use Opal\Io\IO;
use Opal\Type\Str;

Sequence::of('redis://cache', 'pgsql://db', 'smtp://mail')
    ->map(Str::from(...))
    ->find(fn(Str $dsn) => $dsn->startsWith('pgsql://'))            // Option<Str>
    ->map(fn(Str $dsn) => new DatabaseConnection($dsn->toString())) // Option<DatabaseConnection>
    ->match(
        fn(DatabaseConnection $conn) => $conn->connect(),
        fn() => IO::eprintln('No database DSN configured'),
    );
```

Collections are immutable: every operation returns a new one.

```php
use Opal\Collection\Sequence;

$users = Sequence::fromArray($allUsers);
$emails = $users
    ->filter(fn(User $u) => $u->isActive())
    ->map(fn(User $u) => $u->email())
    ->unique()
    ->toArray();

$users->size(); // unchanged
```

## Types

| Type           | Purpose                                             | Docs                              |
| -------------- | --------------------------------------------------- | --------------------------------- |
| `Option<T>`    | A value or nothing: `Some(value)` or `None`         | [option.md](./docs/option.md)     |
| `Result<T, E>` | A success or a failure: `Ok(value)` or `Err(error)` | [result.md](./docs/result.md)     |
| `Sequence<T>`  | Ordered list                                        | [sequence.md](./docs/sequence.md) |
| `Map<K, V>`    | Key-value collection with O(1) lookups              | [map.md](./docs/map.md)           |
| `Set<T>`       | Unique values, set operations                       | [set.md](./docs/set.md)           |
| `Iter<T>`      | Lazy sequence, run on demand                        | [iter.md](./docs/iter.md)         |
| `Pair<A, B>`   | Two values                                          | [pair.md](./docs/pair.md)         |
| `Str`          | UTF-8 string                                        | [str.md](./docs/str.md)           |
| `Char`         | One Unicode code point                              | [char.md](./docs/char.md)         |
| `Integer`      | Checked, saturating and wrapping arithmetic, opt-in | [integer.md](./docs/integer.md)   |
| `Double`       | Float with math functions, opt-in                   | [double.md](./docs/double.md)     |
| `Unit`         | No meaningful value, like Rust's `()`               |                                   |

## Modules

| Module     | Purpose                                                        | Docs                                                             |
| ---------- | -------------------------------------------------------------- | ---------------------------------------------------------------- |
| Filesystem | `File`, `Directory`, `Link`, `Path`, `Metadata`, `Permissions` | [filesystem.md](./docs/filesystem.md), [path.md](./docs/path.md) |
| Process    | Commands, pipelines, interactive processes                     | [process.md](./docs/process.md)                                  |
| Fmt        | Rust-style `{}` formatting                                     | [fmt.md](./docs/fmt.md)                                          |
| IO         | stdin, stdout, stderr                                          | [io.md](./docs/io.md)                                            |
| Json       | Encoding, decoding, validation                                 | [json.md](./docs/json.md)                                        |
| Time       | `SystemTime`, `Instant`, with PHP's native `Time\Duration`     | [time.md](./docs/time.md)                                        |

## Design

Four choices, explained in [design.md](./docs/design.md):

- **Types are checked by Psalm**, at level 1, not at runtime.
- **Values are immutable**: every operation returns a new instance, like `DateTimeImmutable`.
- **Composition**: `map`, `flatMap`, `filter` and `fold` on Option, Result and the collections.
- **Explicit errors**: `Result` for expected failures, `throw` only for programming errors.

## Requirements

- Unix (Linux, macOS). Windows is not supported.
- PHP 8.6 or later.
- `ext-mbstring` and `ext-intl`.

## Acknowledgments

Inspired by Rust's standard library and by the work of [Baptiste Langlade](https://github.com/baptouuuu) on [Innmind](https://github.com/Innmind), which brought functional patterns and immutable data structures to PHP.

## Contributing

See [CONTRIBUTING.md](./CONTRIBUTING.md) for setup, workflow and code standards.

## License

MIT
