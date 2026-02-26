# Opal

**A type-safe, immutable standard library for PHP**

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-8892BF.svg)](https://www.php.net/)
[![Psalm Level 1](https://img.shields.io/badge/Psalm-Level%201-brightgreen.svg)](https://psalm.dev/)

> [!IMPORTANT]
> This project is experimental and under active development. Not yet ready for production use.

## Overview

Opal is a standard library for PHP partially inspired by Rust, bringing functional programming patterns and safe abstractions to PHP. It provides a cohesive collection of types and modules that work together to enable more robust and expressive development.

### Core Types

- `Option`: Represents optional values (`Some` or `None`) — eliminates null reference errors
- `Result`: Represents success (`Ok`) or failure (`Err`) — explicit error handling without exceptions
- `Sequence`: An ordered, immutable collection with functional operations (map, filter, fold, flatMap)
- `Map`: A key-value collection with O(1) lookups, supporting both scalar and object keys
- `Set`: A collection of unique values with mathematical set operations
- `Str`: An immutable string type with strong UTF-8 support and 50+ chainable methods
- `Char`: An immutable Unicode character type with classification and conversion operations
- `Integer`: An immutable wrapper around PHP integers with overflow handling and safe arithmetic
- `Double`: An immutable wrapper around PHP floats with mathematical functions and precision handling
- `Unit`: A type representing "no meaningful value"
- `Pair`: An immutable two-element tuple `Pair<A, B>`

### Standard Library Modules

- **Fmt**: String formatting with Rust-inspired `{}` placeholders (positional and named)
- **Filesystem**: File, directory, and link operations with type-safe error handling
- **Process**: Safe process spawning, pipeline execution, and stream I/O with typed errors
- **IO**: Standard input/output with `Result` types and `Fmt` formatting
- **Json**: Safe JSON encoding, decoding, and validation with `Result` types
- **Path**: Unix path manipulation and validation
- **Time**: Precise time handling with `SystemTime` and `Duration` types

## Installation

```bash
composer require opal/opal-std
```

## Quick Start

```php
use Opal\Collection\Sequence;
use Opal\Filesystem\File;
use Opal\Io\IO;
use Opal\Json\Json;
use Opal\Result\Result;
use Opal\Type\Str;

// Read a config file, decode JSON, extract a value — each step can fail independently
File::withOpen(
    '/app/config.json', 
    fn(File $file): Result => $file
        ->readAll()
        ->map(fn(Str $s) => $s->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
)
    ->map(fn(array $c) => $c['port'] ?? 3000)
    ->match(
        fn(int $p) => IO::println("Starting on port {port}", port: $p),
        fn($e) => IO::eprintln("Config error: {error} ", error: $e->getMessage()),
    );

// Collections with safe access via Option
$greetings = Sequence::of('Alice', 'Bob', 'Charlie')
    ->map(fn(string $name) => Str::of($name))
    ->find(fn(Str $name) => $name->startsWith('B'))
    ->map(fn(Str $name) => $name->prepend('Hello, '))
    ->unwrapOr(Str::of('No match found'));
```

## Core Types

### Option

Represents an optional value — `Some(value)` or `None`. See [Option Documentation](./docs/option.md).

```php
$some = Option::some(42);
$none = Option::none();

// Pattern matching
$result = $some->match(
    fn($value) => "Got: $value",
    fn() => "Nothing"
);

// Monadic chaining — propagates None automatically
$result = Sequence::of(10, 20, 30)
    ->get(1)                                         // Option::some(20)
    ->flatMap(fn($val) => $val > 10
        ? Option::some($val * 2)
        : Option::none()
    );                                               // Option::some(40)

// Bridge to Result
$result = $some->toResult(new \RuntimeException('Missing value'));
```

### Result

Represents success (`Ok<T>`) or failure (`Err<E>`). Enables railway-oriented programming. See [Result Documentation](./docs/result.md).

```php
$ok = Result::ok(42);
$err = Result::err("Not found");

// Railway-oriented programming — short-circuit on first error
$result = Str::of('42')
    ->parseInteger()                                 // Result::ok(Integer::of(42))
    ->flatMap(fn(Integer $n) => $n->gt(0)
        ? Result::ok($n)
        : Result::err('Must be positive')
    );

// Fallback strategies
$config = File::withOpen('/app/config.json', fn(File $f): Result => $f->readAll())
    ->orElse(fn($e) => File::withOpen('/app/config.default.json', fn(File $f): Result => $f->readAll()))
    ->orElse(fn($e) => Result::ok(Str::of('{}')));
```

### Sequence

An ordered, immutable collection of elements. See [Sequence Documentation](./docs/sequence.md).

```php
$seq = Sequence::of(1, 2, 3, 4, 5);

$result = $seq
    ->map(fn($n) => $n * 2)
    ->filter(fn($n) => $n > 5)
    ->fold(fn($acc, $n) => $acc + $n, 0); // 24

// Safe access returns Option
$third = $seq
    ->get(2)
    ->unwrapOr(0); // 3
    
$first = $seq->first(); // Option::some(1)
```

### Map

An immutable key-value collection with O(1) lookups. See [Map Documentation](./docs/map.md).

```php
$scores = Map::of('Alice', 95)
    ->add('Bob', 78)
    ->add('Charlie', 92);

$aliceScore = $scores
    ->get('Alice')
    ->unwrapOr(0); // 95
    
$bobScore = $scores
    ->get('Bob')
    ->unwrapOr(0); // 78

// Object keys supported
$user = new User('Alice');
$roles = Map::of($user, 'admin');

$admin = $roles
    ->get($user)
    ->unwrap(); // 'admin'
```

### Set

An immutable collection of unique values with set operations. See [Set Documentation](./docs/set.md).

```php
$backend = Set::of('PHP', 'Rust', 'Go', 'Java');
$systems = Set::of('Rust', 'C', 'Go', 'Zig');

$common = $backend->intersection($systems);    // {'Rust', 'Go'}
$only = $backend->difference($systems);        // {'PHP', 'Java'}
$backend->isSuperset(Set::of('PHP', 'Rust'));  // true
```

### Str

An immutable UTF-8 string type. See [Str Documentation](./docs/str.md).

```php
$str = Str::of('Hello World');

$str->size();                          // 11
$str->contains('World');               // true
$str->toLowercase();                   // Str('hello world')
$str->split(' ');                      // Sequence of Str

// Parsing returns Result
Str::of('42')->parseInt();             // Result::ok(42)
Str::of('42')->parseInteger();         // Result::ok(Integer::of(42))

// Safe character access returns Option<Char>
$str->get(0)->map(fn(Char $c) => $c->toLowercase());
```

### Char

An immutable Unicode character type. See [Char Documentation](./docs/char.md).

```php
$char = Char::of('A');
$char->isAlphabetic();    // true
$char->isUppercase();     // true
$char->toLowercase();     // Char('a')

Char::of('e')->isAscii();         // true
Char::ofDigit(5);                 // Char('5')
```

### Integer

An immutable wrapper around PHP integers with safe arithmetic. See [Integer Documentation](./docs/integer.md).

```php
$int = Integer::of(42);

$int->add(10); // Integer::of(52)
$int->div(2);  // Result::ok(Integer::of(21))
$int->div(0);  // Result::err(DivisionByZero)

// Overflow-safe arithmetic
Integer::of(PHP_INT_MAX)->overflowingAdd(1); // Result::err(IntegerOverflow)
Integer::of(PHP_INT_MAX)->saturatingAdd(1);  // Integer::of(PHP_INT_MAX)

// Chaining on Result
Integer::of(100)
    ->div(3)                                 // Result::ok(Integer::of(33))
    ->flatMap(fn(Integer $n) => $n->div(2))  // Result::ok(Integer::of(16))
    ->flatMap(fn(Integer $n) => $n->div(0)); // Result::err(DivisionByZero)
```

### Double

An immutable wrapper around PHP floats with mathematical functions. See [Double Documentation](./docs/double.md).

```php
$d = Double::of(42.5);

$d->add(10.5); // Double::of(53.0)
$d->div(2.0);  // Result::ok(Double::of(21.25))
$d->div(0.0);  // Result::err(DivisionByZero)

// Mathematical functions
Double::of(16.0)->sqrt(); // Double::of(4.0)
Double::pi()->sin();      // Double::of(~0.0)
Double::of(1.0)->exp();   // Double::of(2.718...)

// Approximate equality
Double::of(0.1)->add(0.2)->approxEq(0.3); // true
```

## Modules

### Filesystem

File, directory, and link operations with concrete abstractions. See [Filesystem Documentation](./docs/filesystem.md).

```php
// Scoped pattern: open, read, auto-close
$content = File::withOpen('/etc/hosts', fn(File $f): Result => $f->readAll());

// Handle-based streaming for large files
$file = File::open('/path/to/large.csv')->unwrap();
while (($line = $file->readLine()->unwrap())->isSome()) {
    // Process line...
}
$file->close();

// Directory and link operations
Directory::createAll('/path/to/deeply/nested/dir')->unwrap();
Link::sym('/path/to/target', '/path/to/link')->unwrap();
```

### Process

Safe process spawning with shell bypass for security. See [Process Documentation](./docs/process.md).

```php
// Simple command execution
$result = Command::of('echo')
    ->withArg('hello')
    ->run();
    
$result->match(
    fn(Output $output) => IO::println($output->stdout()), // "hello\n"
    fn($error) => IO::eprintln(
        match (true) {
            $error instanceof Output => $error->stderr(),
            $error instanceof ProcessTimeout => 'Timed out',
            default => $error->getMessage(),
        },
    ),
);

// Pipeline
$result = Command::of('echo')
    ->withArg('banana apple cherry apple')
    ->pipe(Command::of('tr')->withArg(' ')->withArg("\n"))
    ->pipe(Command::of('sort'))
    ->pipe(Command::of('uniq'))
    ->output();

// Full control with ProcessBuilder
$process = ProcessBuilder::command('cat')
    ->workingDirectory('/tmp')
    ->env('LANG', 'en_US.UTF-8')
    ->spawn()
    ->unwrap();
```

### Fmt

String formatting with Rust-inspired `{}` placeholders. See [Fmt Documentation](./docs/fmt.md).

```php
Fmt::str('Hello, {}!', 'Alice');                          // Str('Hello, Alice!')
Fmt::str('{} + {} = {}', 1, 2, 3);                        // Str('1 + 2 = 3')
Fmt::str('{host}:{port}', host: 'localhost', port: 5432); // Str('localhost:5432')
```

### IO

Type-safe standard I/O with `Fmt` formatting. See [IO Documentation](./docs/io.md).

```php
IO::println('Hello, {}!', 'Alice');
IO::println('{} + {} = {}', 1, 2, 3);
IO::println('Connecting to {host}:{port}', host: 'localhost', port: 5432);
IO::eprintln('Error: {}', 'file not found');

$name = IO::readLine(Str::of('Enter name: '));
```

### Json

Safe JSON wrappers returning `Result` types. See [Json Documentation](./docs/json.md).

```php
Json::encode(['name' => 'Alice', 'age' => 30]);     // Result::ok('{"name":"Alice","age":30}')
Json::decode('{"name":"Alice"}');                   // Result::ok(['name' => 'Alice'])
Json::validate('{invalid}');                        // Result::err(JsonValidationError)
```

### Path

Unix path manipulation and validation. See [Path Documentation](./docs/path.md).

```php
$path = Path::of('/var/www/html/index.php');

$path->parent();       // Option<Path>
$path->fileName();     // Option<Str>
$path->extension();    // Option<Str>
$path->isAbsolute();   // true

// Safe nested navigation
Path::of('/var/www/html/index.php')
    ->parent()                                       // Option::some(Path('/var/www/html'))
    ->flatMap(fn(Path $path) => $path->parent())     // Option::some(Path('/var/www'))
    ->flatMap(fn(Path $path) => $path->fileName());  // Option::some(Str('www'))
```

### Time

Precise time handling with nanosecond precision. See [Time Documentation](./docs/time.md).

```php
$now = SystemTime::now();

// Duration arithmetic
$oneHour = Duration::ofHours(1);
$futureTime = $now
    ->add($oneHour)
    ->unwrap();

// Measuring elapsed time
$start = SystemTime::now();
// ... some operation ...
$elapsed = SystemTime::now()
    ->durationSince($start)
    ->unwrap();

// High precision
$precise = Duration::new(1, 500_000_000); // 1.5 seconds
$doubled = $precise
    ->mul(2)
    ->unwrap(); // 3 seconds
```

## Design Philosophy

- **Type safety through static analysis** — no runtime type checking, enforced via PHPDoc + Psalm
- **Immutable data structures** — every operation returns a new instance, preventing unexpected side effects
- **Functional programming patterns** — map, filter, fold, flatMap, monadic composition
- **Explicit error handling** — `Option` and `Result` types instead of exceptions or null

### Immutability

All value types are `final readonly class` with `@psalm-immutable`. This prevents the side effects that PHP's reference semantics would otherwise allow. The exception is OS resource wrappers (`File`, `Process`) which are inherently stateful — see [Design Documentation](./docs/design.md) for details.

| Operation | Rust (Mutable) | Opal (Immutable) |
| :-- | :-- | :-- |
| Add element | `vec.push(item)` (in-place) | `$seq->add($item)` (new Sequence) |
| Concatenate | `s1.push_str(&s2)` | `$s1->append($s2)` (new Str) |

For the full design rationale (monadic composition, type strategy, divergences from Rust, mutable handles), see [Design Documentation](./docs/design.md).

## Type Safety

Type safety is enforced **only through static analysis**. There are no runtime type checks. It is strongly recommended to use a static analyzer like [Psalm](https://psalm.dev/) (this project uses Psalm level 1).

Without static analysis, nothing prevents adding mixed types to a generic collection:

```php
$seq = Sequence::of(1, 2, 3)->add('string');
$seq->map(fn($n) => $n * 2); // TypeError at runtime
```

## Requirements

- **Unix-like operating system** (Linux, macOS). Windows is not supported.
- PHP 8.3+
- Extensions:
  - `ext-mbstring` — UTF-8 string handling (`Str`)
  - `ext-intl` — Unicode normalization and character classification (`Str`, `Char`)
  - `ext-iconv` — Character encoding conversion (`Str`)
  - `ext-posix` — Process utilities (`Process`, Unix-only)
  - `ext-pcntl` — Process control signals (`Process`, Unix-only)

## Architecture

The library is organized into two layers:

- **Primitives** (`Integer`, `Double`, `Str`, `Char`) — Immutable wrappers around PHP native types. No external dependency.
- **Modules** — Higher-level abstractions that build on Primitives and interact with the system:
  - **Core Types** (`Option`, `Result`, `Unit`, `Pair`) — Foundational algebraic types
  - **Collections** (`Sequence`, `Map`, `Set`) — Immutable data structures with functional operations
  - **Filesystem** — File, directory, and link operations using `Path`, `Result`, and core types
  - **Process** — Safe process spawning with signals, pipelines, and typed errors
  - **Fmt** — String formatting with Rust-inspired `{}` placeholders
  - **IO** — Standard input/output with `Result` and `Fmt::str()`
  - **Json** — Safe JSON encoding/decoding with `Result` and `Str` integration
  - **Path** — Unix path manipulation and validation
  - **Time** — `SystemTime` and `Duration` with overflow-safe arithmetic

### Constructor conventions

- `of(...)` — Creates an instance from values. The primary constructor for all types.
- `new()` — Creates an empty instance (collections only: `Sequence::new()`, `Map::new()`).
- `ofArray(...)` — Creates from an existing array (collections only, optimized for large datasets).

All modules follow consistent patterns for error handling, immutability, and functional composition.

## Acknowledgments

Besides Rust and other multi-paradigm languages, this project is also inspired by the work of [Baptiste Langlade](https://github.com/baptouuuu) through his organization [Innmind](https://github.com/Innmind), which has greatly contributed to bringing functional programming patterns and immutable data structures to PHP.

## Contributing

Contributions are welcome! Feel free to open an issue or submit a pull request.

## License

MIT
