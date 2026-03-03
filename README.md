# Opal

**Safe, expressive PHP — without the boilerplate.**

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-8892BF.svg)](https://www.php.net/)
[![Psalm Level 1](https://img.shields.io/badge/Psalm-Level%201-brightgreen.svg)](https://psalm.dev/)

> [!IMPORTANT]
> This project is experimental and under active development. Not yet ready for production use.

Opal is a standard library for PHP inspired by Rust, bringing functional programming patterns and composable, type-safe abstractions that work with static analysis.

## Why Opal?

Opal brings `Option`, `Result`, and typed collections to PHP — offering an alternative approach where errors are values you compose and absence is explicit.

**`Option` for explicit absence handling:**

```php
// Optional values propagate naturally — no need to check each step
$repo->find($id)                             // Option<User>
    ->flatMap(fn(User $u) => $u->getEmail()) // Option<string>
    ->unwrapOr('No email');
```

**`Result` for composable error handling:**

```php
// Each step can fail — errors compose through the pipeline
$data = File::withOpen($path, fn(File $f): Result => $f->readAll())
    ->map(fn(Str $s) => $s->toString())
    ->flatMap(fn(string $json) => Json::decode($json))
    ->unwrapOr(['port' => 3000]);
```

**`Sequence` for declarative transformations:**

```php
// Filter, transform, collect — without mutation
$active = Sequence::ofArray($users)
    ->filter(fn(User $u) => $u->isActive())
    ->map(fn(User $u) => Str::of($u->getName())->toUppercase());
```

## Installation

```bash
composer require opal/opal-std
```

## Quick Start

### Handle errors as values

```php
use Opal\Result\Result;
use Opal\Type\Str;

// Parse, validate, transform — any step can fail
$result = Str::of($input)
    ->parseInt()                                          // Result<int, ParseError>
    ->flatMap(fn(int $n) => $n > 0 && $n <= 65535
        ? Result::ok($n)
        : Result::err('Port must be between 1 and 65535')
    )
    ->map(fn(int $port) => "http://localhost:{$port}");

$result->match(
    fn(string $url) => IO::println('Listening on {}', $url),
    fn($error) => IO::eprintln('Invalid port: {}', $error),
);
```

### Work with optional values

```php
use Opal\Option\Option;
use Opal\Collection\Sequence;

// Safe access — no null, no IndexOutOfBounds
Sequence::of('redis://cache', 'pgsql://db', 'smtp://mail')
    ->find(fn(string $dsn) => str_starts_with($dsn, 'pgsql://'))  // Option<string>
    ->map(fn(string $dsn) => new DatabaseConnection($dsn))
    ->match(
        fn($conn) => $conn->connect(),
        fn() => IO::eprintln('No database DSN configured'),
    );
```

### Read files safely

```php
use Opal\Filesystem\File;
use Opal\Json\Json;
use Opal\Result\Result;

// Open, read, parse — auto-closed, each step returns Result
$config = File::withOpen('/app/config.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $s) => $s->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
)
    ->orElse(fn() => Result::ok(['port' => 3000, 'debug' => false]));
```

## Core Types

### Option

Represents an optional value — `Some(value)` or `None`. Eliminates null reference errors. See [documentation](./docs/option.md).

```php
$user = $repo->find($id);                                // Option<User>
$name = $user->map(fn(User $u) => $u->getName());        // Option<string>
$greeting = $name->unwrapOr('Guest');                     // string

// Bridge to Result when absence is an error
$user->toResult(new UserNotFound($id));                   // Result<User, UserNotFound>
```

### Result

Represents success (`Ok<T>`) or failure (`Err<E>`). Enables railway-oriented programming. See [documentation](./docs/result.md).

```php
// Fallback chain — try primary, then secondary, then default
$config = File::withOpen('config.json', fn(File $f): Result => $f->readAll())
    ->orElse(fn() => File::withOpen('config.default.json', fn(File $f): Result => $f->readAll()))
    ->orElse(fn() => Result::ok(Str::of('{}')));
```

### Sequence

An ordered, immutable collection with functional operations. See [documentation](./docs/sequence.md).

```php
$emails = Sequence::ofArray($users)
    ->filter(fn(User $u) => $u->isActive())
    ->map(fn(User $u) => $u->getEmail())
    ->unique()
    ->toArray();
```

### Map

An immutable key-value collection with O(1) lookups. See [documentation](./docs/map.md).

```php
$env = Map::of('APP_ENV', 'production')
    ->add('APP_DEBUG', 'false')
    ->add('APP_PORT', '8080');

$port = $env->get('APP_PORT')
    ->map(fn(string $v) => (int) $v)
    ->unwrapOr(3000);
```

### Set

An immutable collection of unique values with set operations. See [documentation](./docs/set.md).

```php
$required = Set::of('name', 'email', 'password');
$provided = Set::of('name', 'email');

$missing = $required->difference($provided);  // {'password'}
```

### Str

An immutable UTF-8 oriented string type. See [documentation](./docs/str.md).

```php
$slug = Str::of('  Hello World! ')
    ->trim()
    ->toLowercase()
    ->replace(' ', '-');  // Str('hello-world!')

// Parsing with Result
Str::of('42')->parseInt();       // Result::ok(42)
Str::of('abc')->parseInt();      // Result::err(ParseError)
```

### Other Types

| Type | Purpose | Documentation |
|---|---|---|
| `Char` | Immutable Unicode character with classification | [docs](./docs/char.md) |
| `Integer` | Overflow-safe integer arithmetic | [docs](./docs/integer.md) |
| `Double` | Float with mathematical functions | [docs](./docs/double.md) |
| `Pair<A, B>` | Immutable two-element tuple | [docs](./docs/pair.md) |
| `Unit` | Represents "no meaningful value" (like Rust's `()`) | — |

## Modules

### Filesystem

File, directory, and link operations with Result-based error handling. See [documentation](./docs/filesystem.md).

```php
// Scoped pattern: open, read, auto-close
$content = File::withOpen('/etc/hosts', fn(File $f): Result => $f->readAll());

// Handle-based streaming for large files
$file = File::open('/var/log/app.log')->unwrap();
while (($line = $file->readLine()->unwrap())->isSome()) {
    // Process line by line
}
$file->close();

// Directory and link operations
Directory::createAll('/var/data/cache')->unwrap();
```

### Process

Safe process spawning with shell bypass. See [documentation](./docs/process.md).

```php
// Simple command
$result = Command::of('git')->withArg('status')->run();

// Pipeline — echo | tr | sort | uniq
$sorted = Command::of('echo')
    ->withArg('banana apple cherry apple')
    ->pipe(Command::of('tr')->withArg(' ')->withArg("\n"))
    ->pipe(Command::of('sort'))
    ->pipe(Command::of('uniq'))
    ->output();
```

### Fmt

Rust-inspired string formatting with `{}` placeholders. See [documentation](./docs/fmt.md).

```php
Fmt::str('Hello, {}!', 'Alice');                          // Str('Hello, Alice!')
Fmt::str('{host}:{port}', host: 'localhost', port: 5432); // Str('localhost:5432')
```

### IO

Type-safe standard I/O with `Fmt` formatting. See [documentation](./docs/io.md).

```php
IO::println('Connecting to {host}:{port}', host: 'localhost', port: 5432);
IO::eprintln('Error: {}', 'file not found');

$name = IO::readLine(Str::of('Enter name: '));
```

### Json

Safe JSON encoding/decoding with `Result` types. See [documentation](./docs/json.md).

```php
Json::encode(['name' => 'Alice', 'age' => 30]);  // Result::ok('{"name":"Alice","age":30}')
Json::decode('{"name":"Alice"}');                 // Result::ok(['name' => 'Alice'])
Json::validate('{invalid}');                      // Result::err(JsonValidationError)
```

### Path

Unix path manipulation and validation. See [documentation](./docs/path.md).

```php
$path = Path::of('/var/www/html/index.php');

$path->extension();    // Option::some(Str('php'))
$path->parent();       // Option::some(Path('/var/www/html'))
$path->isAbsolute();   // true

// Safe navigation
$path->parent()
    ->flatMap(fn(Path $p) => $p->parent())
    ->flatMap(fn(Path $p) => $p->fileName());   // Option::some(Str('www'))
```

### Time

Precise time handling with nanosecond precision. See [documentation](./docs/time.md).

```php
// Measure elapsed time
$start = SystemTime::now();
// ... operation ...
$elapsed = SystemTime::now()->durationSince($start)->unwrap();

// Duration arithmetic
$timeout = Duration::ofSeconds(30);
$doubled = $timeout->mul(2)->unwrap();
```

## Design Philosophy

- **Type safety through static analysis** — no runtime type checking, enforced via PHPDoc + Psalm
- **Immutable data structures** — every operation returns a new instance
- **Functional programming patterns** — map, filter, fold, flatMap, monadic composition
- **Explicit error handling** — `Option` and `Result` for foreseeable failures; `throw` only for programming errors (`unwrap()` on absent values, malformed format strings)

All value types are `final readonly class` with `@psalm-immutable`. The exception is OS resource wrappers (`File`, `Process`) which are inherently stateful — see [Design Documentation](./docs/design.md) for details.

| Operation | Rust (Mutable) | Opal (Immutable) |
| :-- | :-- | :-- |
| Add element | `vec.push(item)` (in-place) | `$seq->add($item)` (new Sequence) |
| Concatenate | `s1.push_str(&s2)` | `$s1->append($s2)` (new Str) |

### Constructor conventions

- `of(...)` — Creates an instance from values. The primary constructor for all types.
- `new()` — Creates an empty instance (collections only: `Sequence::new()`, `Map::new()`).
- `ofArray(...)` — Creates from an existing array (collections only, optimized for large datasets).

## Requirements

- **Unix-like operating system** (Linux, macOS). Windows is not supported.
- PHP 8.3+
- Required extensions:
  - `ext-mbstring` — UTF-8 string handling (`Str`)
  - `ext-intl` — Unicode normalization and character classification (`Str`, `Char`)
- Optional extensions:
  - `ext-iconv` — Character encoding conversion (`Str::forceUtf8()`)
  - `ext-posix` — Signal handling (`Process` module, Unix-only)
  - `ext-pcntl` — Process control (`Process` module, Unix-only)

## Architecture

The library is organized by namespace, each mapping to a `src/` directory:

| Namespace | Contents | Role |
|---|---|---|
| `Opal\Option` | `Option` | Optional values (`Some` / `None`) |
| `Opal\Result` | `Result` | Failable operations (`Ok` / `Err`) |
| `Opal\Type` | `Str`, `Char`, `Integer`, `Double`, `Unit` | Immutable wrappers around PHP native types |
| `Opal\Collection` | `Sequence`, `Map`, `Set`, `Pair` | Immutable data structures |
| `Opal\Filesystem` | `File`, `Directory`, `Link`, `Path`, `Metadata`, `Permissions`, `FileTimes`, `FileType` | Filesystem operations, path manipulation, metadata |
| `Opal\Process` | `Command`, `ProcessBuilder`, `Process`, `Output`, `Status`, `StreamReader`, `StreamWriter`, `ProcessStreams`, `StreamDescriptor`, `FileDescriptor` | Process spawning, pipelines, stream I/O |
| `Opal\Fmt` | `Fmt` | Rust-style string formatting |
| `Opal\Io` | `IO` | Standard input/output |
| `Opal\Json` | `Json` | JSON encoding/decoding/validation |
| `Opal\Time` | `SystemTime`, `Duration` | Time handling with overflow-safe arithmetic |

## Acknowledgments

Besides Rust and other multi-paradigm languages, this project is also inspired by the work of [Baptiste Langlade](https://github.com/baptouuuu) through his organization [Innmind](https://github.com/Innmind), which has greatly contributed to bringing functional programming patterns and immutable data structures to PHP.

## Contributing

Contributions are welcome! See [CONTRIBUTING.md](./CONTRIBUTING.md) for setup, workflow, and code standards.

## License

MIT
