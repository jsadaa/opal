# Opal

**Safe, expressive PHP — without the boilerplate.**

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.6+](https://img.shields.io/badge/PHP-8.6%2B-8892BF.svg)](https://www.php.net/)
[![Psalm Level 1](https://img.shields.io/badge/Psalm-Level%201-brightgreen.svg)](https://psalm.dev/)

> [!IMPORTANT]
> Opal is in **v0.x**: breaking changes may land in any minor release. v0 is a maturation period to surface bugs and uncovered use cases before the API is locked. Pin to an exact version and report rough edges via [GitHub Issues](https://github.com/jsadaa/opal/issues). See [Stability](./docs/stability.md) for details.

PHP mixes `null`, `false`, exceptions, and error codes — often in the same API. Opal replaces this with two types: `Option` for absence, `Result` for failure. No more guessing what a function returns on error.

```php
// Before: null checks, try/catch, manual resource cleanup
$handle = fopen($path, 'r');
if ($handle === false) { /* ... */ }
try {
    $content = fread($handle, filesize($path));
    $config = json_decode($content, true);
    if (json_last_error() !== JSON_ERROR_NONE) { /* ... */ }
} finally {
    fclose($handle);
}

// After: one pipeline, auto-closed, each step is a Result
$config = File::withOpen(
    $path,
    fn(File $file): Result => $file
        ->readAll()
        ->map(fn(Str $content) => $content->toString())
        ->flatMap(fn(string $json) => Json::decode($json)),
)
    ->unwrapOr(['port' => 3000, 'debug' => false]);
```

## Installation

Opal is not on Packagist yet. Install it from GitHub, pinned to an exact version:

```bash
composer config repositories.opal vcs https://github.com/jsadaa/opal
composer require opal/opal-std:0.1.0
```

## Quick Start

### Errors are values you compose

```php
use Opal\Io\IO;
use Opal\Result\Result;
use Opal\Type\Str;

// Parse, validate, transform — any step can fail, errors propagate automatically
$result = Str::of($input)
    ->parseInt()                                          // Result<int, ParseError>
    ->flatMap(fn(int $n) => $n > 0 && $n <= 65535
        ? Result::ok($n)
        : Result::err(new \RangeException('Port must be between 1 and 65535'))
    )
    ->map(fn(int $port) => "http://localhost:{$port}");

$result->match(
    fn(string $url) => IO::println('Listening on {}', $url),
    fn(\Throwable $error) => IO::eprintln('Invalid port: {}', $error->getMessage()),
);
```

### Absence is explicit

```php
use Opal\Collection\Sequence;
use Opal\Io\IO;
use Opal\Type\Str;

// No null, no IndexOutOfBounds — Option propagates through the chain
Sequence::of('redis://cache', 'pgsql://db', 'smtp://mail')
    ->map(Str::of(...))
    ->find(fn(Str $dsn) => $dsn->startsWith('pgsql://'))  // Option<Str>
    ->map(fn(Str $dsn) => new DatabaseConnection($dsn->toString()))  // Option<DatabaseConnection>
    ->match(
        fn($conn) => $conn->connect(),
        fn() => IO::eprintln('No database DSN configured'),
    );
```

### Collections are immutable

```php
use Opal\Collection\Sequence;

// The original is never modified — every operation returns a new Sequence
$users = Sequence::of(...$allUsers);
$active = $users
    ->filter(fn(User $u) => $u->isActive())
    ->map(fn(User $u) => $u->getEmail())
    ->unique()
    ->toArray();

$users->size(); // unchanged
```

## Types

| Type           | Purpose                                                   | Documentation              |
| -------------- | --------------------------------------------------------- | -------------------------- |
| `Option<T>`    | Optional value — `Some(value)` or `None`                  | [docs](./docs/option.md)   |
| `Result<T, E>` | Success or failure — `Ok(value)` or `Err(error)`          | [docs](./docs/result.md)   |
| `Sequence<T>`  | Ordered, immutable collection with functional operations  | [docs](./docs/sequence.md) |
| `Map<K, V>`    | Immutable key-value collection with O(1) lookups          | [docs](./docs/map.md)      |
| `Set<T>`       | Immutable collection of unique values with set operations | [docs](./docs/set.md)      |
| `Str`          | Immutable UTF-8 string with chainable operations          | [docs](./docs/str.md)      |
| `Char`         | Immutable Unicode character with classification           | [docs](./docs/char.md)     |
| `Integer`      | Overflow-safe integer arithmetic (opt-in toolbox)         | [docs](./docs/integer.md)  |
| `Double`       | Float with mathematical functions (opt-in toolbox)        | [docs](./docs/double.md)   |
| `Pair<A, B>`   | Immutable two-element tuple                               | [docs](./docs/pair.md)     |
| `Unit`         | No meaningful value (like Rust's `()`)                    | —                          |

## Modules

| Module     | Purpose                                                        | Documentation                                        |
| ---------- | -------------------------------------------------------------- | ---------------------------------------------------- |
| Filesystem | `File`, `Directory`, `Link`, `Path`, `Metadata`, `Permissions` | [docs](./docs/filesystem.md), [Path](./docs/path.md) |
| Process    | Safe process spawning, pipelines, stream I/O                   | [docs](./docs/process.md)                            |
| Fmt        | Rust-style `{}` string formatting                              | [docs](./docs/fmt.md)                                |
| IO         | Type-safe stdin/stdout/stderr                                  | [docs](./docs/io.md)                                 |
| Json       | JSON encoding/decoding/validation                              | [docs](./docs/json.md)                               |
| Time       | `SystemTime` with nanosecond precision, PHP's `Time\Duration`  | [docs](./docs/time.md)                               |

## Design Philosophy

Opal makes four deliberate choices. See the full [Design Documentation](./docs/design.md) for rationale and trade-offs.

- **Type safety through static analysis** — no runtime type checking, enforced via PHPDoc + Psalm level 1
- **Immutable data structures** — every operation returns a new instance, like PHP's `DateTimeImmutable`
- **Functional composition** — `map`, `flatMap`, `filter`, `fold` on Option, Result, and collections
- **Explicit error handling** — `Result` for foreseeable failures, `throw` only for programming errors

## Requirements

- **Unix-like OS** (Linux, macOS). Windows is not supported.
- PHP 8.6+
- Required extensions: `ext-mbstring`, `ext-intl`
- `ext-pcntl` for `Process::kill()` and process timeouts
- CLI SAPI for `IO` and `Command` pipelines, which write to `STDOUT` and `STDERR`

## Acknowledgments

Inspired by Rust's standard library and the work of [Baptiste Langlade](https://github.com/baptouuuu) through [Innmind](https://github.com/Innmind), which brought functional programming patterns and immutable data structures to PHP.

## Contributing

See [CONTRIBUTING.md](./CONTRIBUTING.md) for setup, workflow, and code standards.

## License

MIT
