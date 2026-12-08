# Design Philosophy

## Table of Contents

- [Principles](#principles)
- [Constructor conventions](#constructor-conventions)
- [When to Throw vs When to Return `Result`](#when-to-throw-vs-when-to-return-result)
- [Type Strategy — Native Types vs Wrapper Types](#type-strategy--native-types-vs-wrapper-types)
- [Monadic Composition with `Option` and `Result`](#monadic-composition-with-option-and-result)
- [Why Immutability?](#why-immutability)
- [The Exception: Mutable Handles for OS Resources](#the-exception-mutable-handles-for-os-resources)

## Principles

This document explains the "why" behind the library's design choices. For API details, see the individual module docs.

- **Type safety through static analysis** (no runtime type checking)
- **Immutable data structures** with method chaining
- **Functional programming patterns** (map, filter, fold, flatMap)
- **Explicit error handling** with [`Option`](./option.md) and [`Result`](./result.md) types instead of exceptions or nulls

## Constructor conventions

For value types (`Str`, `Integer`, `Sequence`, `Map`, `Set`, `Pair`, …):

- `of(...)` — primary constructor
- `new()` — empty instance (collections: `Sequence::new()`, `Map::new()`, `Set::new()`)
- `ofArray(...)` — from an existing array (collections, optimized for large datasets)

Resource wrappers (`File`, `Directory`, `Link`, `Process`, `Command`, …) do not follow this convention — they use operation-specific verbs (`File::open`, `File::create`, `File::withOpen`, `Directory::create`, `Process::ofHandle`, …) because instantiation involves I/O and may fail.

## When to Throw vs When to Return `Result`

The library makes a strict distinction between two categories of failure:

**Expected runtime failures** — conditions outside the program's control, foreseeable at design time, that the caller is expected to handle. These return `Result<T, E>`:

- File not found, permission denied, disk full
- JSON parse error, integer overflow, division by zero
- Process spawn failed, network timeout

**Programming errors** — bugs that should never occur in correct code, where throwing is the right signal. These `throw`:

- `unwrap()` on `None` or `Err` — the caller asserted a condition that wasn't met
- `Fmt::str()` with too few arguments or a non-Stringable argument — the format template is misused. Extra arguments and unknown named placeholders are left as is.

The key question is: _can the caller reasonably anticipate and recover from this failure at runtime?_ If yes, `Result`. If the failure indicates a bug in the calling code, `throw`.

This means `Fmt::str()` deliberately throws rather than returning `Result`. Format templates are almost always literals — an arity mismatch is a programmer mistake, not an execution condition. Wrapping every formatting call in a `Result` would impose ceremony on a path that should never fail in correct code, and would degrade the ergonomics of `IO::println`, error messages, and all other formatting-heavy call sites.

## Type Strategy — Native Types vs Wrapper Types

The library distinguishes between **wrapper types** used as rich toolboxes and **native types** used for simple values:

- **[`Str`](./str.md)** is the primary wrapper type — used everywhere for UTF-8 safety, chainable operations, and immutability guarantees. `size()` and `byteSize()` return native `int`.
- **[`Integer`](./integer.md) / [`Double`](./double.md)** are **opt-in math toolboxes** — use them when you need advanced chaining (overflow checking, logarithms, trigonometry, bitwise operations, etc.). They are not imposed by module APIs.
- **Module APIs** ([`Sequence`](./sequence.md), [`Map`](./map.md), [`Set`](./set.md), [`SystemTime`](./time.md), [`File`](./filesystem.md), `Metadata`, `Permissions`, `Process`) return **native `int` / `float`** for simple values like sizes, counts, timestamps, and PIDs.
- **Bridges**: `Integer::of($value)` enters the math world, `->toInt()` exits. `Str::parseInt()` / `Str::parseFloat()` return native types ; compose with `Integer::of(...)` / `Double::of(...)` if you need the wrapper toolbox.

```php
// Module APIs return native types
$seq->size(); // int
$time->seconds(); // int
$metadata->size(); // int

// Integer/Double for advanced math chaining
$result = Integer::of(100)
    ->div(3) // Result::ok(Integer::of(33))
    ->flatMap(fn(Integer $n) => $n->div(2)); // Result::ok(Integer::of(16))

// Parsing bridges
Str::of('42')->parseInt(); // Result::ok(42)
Str::of('42')->parseInt()->map(Integer::of(...)); // Result::ok(Integer::of(42))
```

## Monadic Composition with `Option` and `Result`

A central pattern in this library is **monadic composition** — chaining operations that may fail or return absent values, without nested `if` / `try` / `null` checks. Two types carry this pattern: `Option<T>` (presence/absence) and `Result<T, E>` (success/failure).

### The key methods

| Method         | On `Option`                       | On `Result`                             | Purpose                                                              |
| -------------- | --------------------------------- | --------------------------------------- | -------------------------------------------------------------------- |
| `map()`        | `(T) -> U`                        | `(T) -> U`                              | Transform the inner value. Can't fail.                               |
| `mapErr()`     | —                                 | `(E) -> F`                              | Transform the error without touching the value.                      |
| `flatMap()`    | `(T) -> Option<U>`                | `(T) -> Result<U, E>`                   | Chain an operation that itself returns Option/Result (monadic bind). |
| `filter()`     | `(T) -> bool`                     | —                                       | Keep Some only if predicate holds, else None.                        |
| `flatten()`    | `Option<Option<T>>` → `Option<T>` | `Result<Result<T,E>,E>` → `Result<T,E>` | Unwrap one level of nesting.                                         |
| `or()`         | `Option<T>`                       | `Result<T, E>`                          | Return self if present/ok, otherwise the provided value (eager).     |
| `orElse()`     | `() -> Option<T>`                 | `(E) -> Result<T, F>`                   | Provide a fallback on None/Err (lazy).                               |
| `inspect()`    | `(T) -> void`                     | `(T) -> void`                           | Execute a side effect without modifying the chain.                   |
| `inspectErr()` | —                                 | `(E) -> void`                           | Execute a side effect on the error path.                             |
| `match()`      | `(T)->U, ()->U`                   | `(T)->U, (E)->V`                        | Exhaustive pattern matching.                                         |
| `unwrapOr()`   | `T`                               | `T`                                     | Extract the value or return a default. Terminal.                     |
| `toOption()`   | —                                 | → `Option<T>`                           | Drop the error, keep only presence.                                  |
| `toResult()`   | → `Result<T, E>`                  | —                                       | Attach an error to absence.                                          |

### `map()` vs `flatMap()` — when to use which

`map()` transforms the inner value with a function that **always succeeds** (returns a plain value). `flatMap()` chains an operation that **can itself fail or be absent** (returns `Option` or `Result`). Using `map()` where `flatMap()` is needed produces nested types (`Option<Option<T>>` or `Result<Result<T, E>, E>`).

```php
// map: transform the value (callback returns a plain value)
$seq
    ->get(0)
    ->map(fn(int $n) => $n * 2); // Option<int>

// flatMap: chain another Optional operation (callback returns an Option)
$seq
    ->get(0)
    ->flatMap(fn(int $n) => $seq->get($n)); // Option<int> — not Option<Option<int>>

// Same logic with Result
Integer::of(10)
    ->div(2)
    ->map(fn(Integer $n) => $n->mul(3)); // Result<Integer, ...>

Integer::of(10)
    ->div(2)
    ->flatMap(fn(Integer $n) => $n->div(0)); // Result<Integer, ...>
```

### Bridging `Option` and `Result`

```php
// Option -> Result with toResult (attach an error to None)
$port = $config
    ->get('port')
    ->toResult(new \RuntimeException('Missing port')); // Result<string, RuntimeException>

// Result -> Option with toOption() (drop the error)
$content = File::withOpen(
    '/optional.txt',
    fn(File $file): Result => $file->readAll(),
)->toOption(); // Some(Str) or None — error discarded
```

### Cross-module pipelines

The real power emerges when chaining across modules — each step can fail independently, and errors propagate automatically:

```php
// File -> JSON -> Validation -> Domain object
$settings = File::withOpen(
    '/app/config.json',
    fn(File $file): Result => $file
        ->readAll() // Result<Str, ReadFailed>
        ->map(fn(Str $s) => $s->toString())
        ->flatMap(fn(string $json) => Json::decode($json)), // Result<array, JsonDecodingError>
)
    ->flatMap(fn(array $c) => isset($c['port'])
        ? Result::ok($c)
        : Result::err(new \RuntimeException('Missing port')),
    )
    ->map(fn(array $c) => AppConfig::of($c)) // Result<AppConfig, ...>
    ->inspectErr(fn($e) => IO::eprintln($e->getMessage())); // Log error without breaking the chain

// Sequence -> Option -> Result (bridge between the two monads)
$result = $users
    ->find(fn(User $u) => $u->isAdmin()) // Option<User>
    ->toResult(new \RuntimeException('No admin found')) // Result<User, RuntimeException>
    ->flatMap(fn(User $u) => $u->loadProfile()); // Result<Profile, ...>
```

## Why Immutability?

Unlike Rust, where **mutability is explicit** (`mut`) and enforced by the ownership system, PHP operates with **mutable objects by default** and implicit reference semantics. This fundamental difference is the main reason why all types in this library are implemented as immutable structures.

### Why Immutability Makes Sense in PHP

- **Avoiding Side Effects** — In PHP, objects are passed by reference, so mutations can propagate unexpectedly across different parts of an application. Immutability eliminates this risk by ensuring every operation returns a new instance.
- **No Native Mutability Controls** — Rust gives fine-grained control over mutability and ownership (`&mut`, borrow checker). PHP lacks these mechanisms. By enforcing immutability at the API level, this library provides a similar guarantee — mirroring patterns seen in PHP's own `DateTimeImmutable`.
- **Memory and Lifecycle Management** — Rust can optimize in-place mutations thanks to its allocator and ownership model. PHP relies on a garbage collector and reference counting, so creating new immutable objects is less problematic and often leads to clearer, safer code.

### Impact on the API — Key Divergences from Rust

| Operation                 | Rust (Mutable)              | Opal (Immutable)                  |
| :------------------------ | :-------------------------- | :-------------------------------- |
| Add element to collection | `vec.push(item)` (in-place) | `$seq->add($item)` (new Sequence) |
| String concatenation      | `s1.push_str(&s2)`          | `$s1->append($s2)` (new Str)      |

```php
// Opal: Immutable chaining
$result = $seq->map(fn($x) => $x * 2)->filter(...);

// Rust: Mutable iterators
let result: Vec<_> = vec.iter().map(|x| x * 2).filter(...).collect();
```

### Performance Considerations

Immutability introduces a memory cost (more frequent copies). In PHP, clarity and safety generally outweigh micro-optimizations, but this is worth considering for performance-critical paths with large collections.

## The Exception: Mutable Handles for OS Resources

While immutability is the default for all value types, some objects wrap **mutable OS resources** (file descriptors, process handles) that are inherently stateful. Forcing immutability on these would introduce real costs:

- **TOCTOU vulnerabilities**: Opening and closing a file for each operation creates a window for race conditions.
- **No streaming**: Without a persistent handle, the only option is to load entire files into memory.
- **Artificial complexity**: Returning a new "immutable" object that re-opens the same OS resource on each call is a leaky abstraction.

The library addresses this with a **two-tier architecture**:

|                                   | Configuration (immutable)        | OS Resource (mutable) |
| --------------------------------- | -------------------------------- | --------------------- |
| **[Process](./process.md)**       | `Command` / `ProcessBuilder`     | `Process`             |
| **[Filesystem](./filesystem.md)** | `Directory`, `Link` (static ops) | `File` (handle-based) |

**Immutable tier** — `Command` builds process configurations immutably (each `withArg()` returns a new instance). `Directory` and `Link` provide stateless static methods. `Permissions` is a pure value object for mode bits.

**Mutable tier** — `Process` wraps a running process with its stdin/stdout/stderr streams. `File` wraps an open file descriptor with seek, read, and write operations.

`File` follows the pattern: explicit `close()` with a `__destruct` safety net. `fclose()` is non-blocking, so a forgotten close is recovered transparently at GC time.

`Process` deliberately omits the `__destruct` safety net. `proc_close()` blocks until the underlying process terminates; a destructor calling it would stall the GC on any spawned long-running process. Prefer `Command::run()` (which manages the lifecycle internally and returns an `Output`) over `Command::spawn()` whenever you do not need to interact with the process. When using `spawn()`, `Process::close()` must be called explicitly — typically in a `finally` block after `wait()`.

Value types (`Str`, `Integer`, `Sequence`, `Metadata`, `Permissions`, `FileTimes`, etc.) remain `final readonly class` with `@psalm-immutable`. Resource wrappers (`File`, `Process`) are `final class` without immutability annotations, reflecting their true nature.
