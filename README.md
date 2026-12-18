# Opal

**A small standard library for PHP: Option, Result, immutable collections and lazy iterators, with Result-based wrappers for files, processes and I/O.**

[![Docs](https://img.shields.io/badge/docs-online-1f7f8c.svg)](https://jsadaa.github.io/opal-php/)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.6+](https://img.shields.io/badge/PHP-8.6%2B-8892BF.svg)](https://www.php.net/)
[![Psalm Level 1](https://img.shields.io/badge/Psalm-Level%201-brightgreen.svg)](https://psalm.dev/)

> [!IMPORTANT]
> Opal is a small personal project: I wrote it for my own needs and to try things out in PHP. It's public but not released yet, and it will keep evolving. In v0.x any minor release may break the API, so pin an exact version and report rough edges on [GitHub Issues](https://github.com/jsadaa/opal-std/issues). See [Stability](./docs/stability.md).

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

Opal has no release yet. Install the development branch:

```bash
composer require opal/std:dev-main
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

| Type                                | Purpose                                             |
| ----------------------------------- | --------------------------------------------------- |
| [`Option<T>`](./docs/option.md)     | A value or nothing: `Some(value)` or `None`         |
| [`Result<T, E>`](./docs/result.md)  | A success or a failure: `Ok(value)` or `Err(error)` |
| [`Sequence<T>`](./docs/sequence.md) | Ordered list                                        |
| [`Map<K, V>`](./docs/map.md)        | Key-value collection with O(1) lookups              |
| [`Set<T>`](./docs/set.md)           | Unique values, set operations                       |
| [`Iter<T>`](./docs/iter.md)         | Lazy sequence, run on demand                        |
| [`Pair<A, B>`](./docs/pair.md)      | Two values                                          |
| [`Str`](./docs/str.md)              | UTF-8 string                                        |
| [`Char`](./docs/char.md)            | One Unicode code point                              |
| [`Integer`](./docs/integer.md)      | Checked, saturating and wrapping arithmetic, opt-in |
| [`Double`](./docs/double.md)        | Float with math functions, opt-in                   |
| `Unit`                              | No meaningful value, like Rust's `()`               |

## Modules

| Module                             | Purpose                                                                          |
| ---------------------------------- | -------------------------------------------------------------------------------- |
| [Filesystem](./docs/filesystem.md) | `File`, `Directory`, `Link`, [`Path`](./docs/path.md), `Metadata`, `Permissions` |
| [Process](./docs/process.md)       | Commands, pipelines, interactive processes                                       |
| [Fmt](./docs/fmt.md)               | Rust-style `{}` formatting                                                       |
| [IO](./docs/io.md)                 | stdin, stdout, stderr                                                            |
| [Json](./docs/json.md)             | Encoding, decoding, validation                                                   |
| [Time](./docs/time.md)             | `SystemTime`, `Instant`, with PHP's native `Time\Duration`                       |

## Design

Four choices, explained in [the design notes](./docs/design.md):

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
