# Design

Why the library looks the way it does. The module docs describe the API.

## Principles

- **Types are checked by Psalm, not at runtime.** PHPDoc generics and Psalm level 1 do the work; the code adds no type checks. A constraint Psalm can express (`int<0, max>`, a set of literals) is part of the type and is not checked again at runtime: outside it, the behavior is undefined. A constrained parameter takes a native type only, since Psalm cannot constrain the value of an `Integer` or a `Str`.
- **Values are immutable.** Every operation returns a new instance, like `DateTimeImmutable`. Only OS resources are mutable (see the last section).
- **Composition over branching.** `map`, `flatMap`, `filter` and `fold` work the same way on `Option`, `Result` and the collections.
- **Errors are explicit.** [`Option`](./option.md) replaces `null`, [`Result`](./result.md) replaces `false`, error codes and expected exceptions.

## Constructors

Value types (`Str`, `Integer`, `Sequence`, `Map`, `Set`, `Pair`…):

- `of(...)` takes the elements or components: `Sequence::of(1, 2, 3)`, `Map::of($key, $value)`, `Pair::of($first, $second)`;
- `from(...)` converts one source: `Str::from('abc')`, `Integer::from(42)`, `Path::from('/tmp')`; `from*()` names the source: `Sequence::fromArray()`, `Char::fromDigit()`, `SystemTime::fromTimestamp()`;
- `new()` builds an empty instance (`Sequence::new()`, `Map::new()`, `Set::new()`).

`Sequence::of($array)` gives a Sequence of one element, the array. `Sequence::fromArray($array)` converts it, faster than `of(...$array)` on large arrays.

Resource wrappers (`File`, `Directory`, `Link`, `Process`, `Command`…) use verbs instead (`File::open()`, `File::create()`, `File::withOpen()`, `Directory::create()`…), because creating them does I/O and can fail. So does `Metadata::read()`, which calls `lstat()`.

## Throw or return a Result

**Expected failures return a `Result<T, E>`.** They come from outside the program, can be foreseen, and the caller is expected to handle them: file not found, permission denied, disk full, invalid JSON, integer overflow, division by zero, a process that fails to start or times out.

**Programming errors throw.** They should not happen in correct code:

- `unwrap()` on `None` or `Err`: the caller asserted something false;
- `Fmt::str()` with a placeholder that has no argument, `{}` or `{name}`, or an argument that cannot be written: the template is misused. Extra arguments are ignored.

The question to ask: can the caller expect this failure and recover at runtime? If yes, `Result`. If it reveals a bug in the calling code, throw.

`Fmt::str()` throws on purpose. Templates are nearly always literals, so a wrong arity is a mistake in the code, not a runtime condition. A `Result` on every call would add ceremony to a path that cannot fail in correct code, and would weigh on `IO::println()`, error messages and every other formatting call. `Fmt::tryStr()` exists for templates that come from outside.

**Positions out of range neither throw nor return an Err.** They depend on the size, which Psalm does not know. A read gives `None` (`get()`, `getRange()`), a change leaves the value unchanged (`insertAt()`, `removeAt()`, `replaceRange()`, `swap()`), and a length or position past the end stops at the end (`take()`, `truncate()`, `splitAt()`).

## Native types and wrapper types

- [`Str`](./str.md) is the main wrapper: Opal uses it for all the text it returns, for UTF-8 safety and chainable operations. Its `size()` and `byteSize()` return a native `int`.
- [`Integer`](./integer.md) and [`Double`](./double.md) are opt-in math toolboxes for checked arithmetic, logarithms, trigonometry or bit operations. No module forces them on you.
- Module APIs ([`Sequence`](./sequence.md), [`Map`](./map.md), [`Set`](./set.md), [`SystemTime`](./time.md), [`File`](./filesystem.md), `Metadata`, `Permissions`, `Process`) take and return a native `int` or `float` for sizes, counts, positions, timestamps and PIDs: no module takes or returns an `Integer` or a `Double`.
- To cross over: `Integer::from($n)` in, `toInt()` out. `Str::parseInt()` and `Str::parseFloat()` return native values; map them with `Integer::from(...)` or `Double::from(...)` when you need the toolbox.

```php
$seq->size();      // int
$time->seconds();  // int
$metadata->size(); // int

Integer::from(100)
    ->div(3)                                 // Ok(Integer(33))
    ->flatMap(fn(Integer $n) => $n->div(2)); // Ok(Integer(16))

Str::from('42')->parseInt(); // Ok(42)
Str::from('42')
    ->parseInt()
    ->map(Integer::from(...)); // Ok(Integer(42))
```

## Composing Option and Result

`Option<T>` (present or absent) and `Result<T, E>` (success or failure) chain operations that may fail or be missing, without nested `if`, `try` or `null` checks.

| Method         | On `Option`                        | On `Result`                                 | Purpose                                                |
| -------------- | ---------------------------------- | ------------------------------------------- | ------------------------------------------------------ |
| `map()`        | `(T) -> U`                         | `(T) -> U`                                  | Transform the value. Cannot fail.                      |
| `mapErr()`     |                                    | `(E) -> F`                                  | Transform the error, leave the value.                  |
| `flatMap()`    | `(T) -> Option<U>`                 | `(T) -> Result<U, E>`                       | Chain an operation that returns an Option or a Result. |
| `filter()`     | `(T) -> bool`                      |                                             | `None` if the predicate fails.                         |
| `flatten()`    | `Option<Option<T>>` to `Option<T>` | `Result<Result<T, E>, E>` to `Result<T, E>` | Remove one level of nesting.                           |
| `or()`         | `Option<T>`                        | `Result<T, E>`                              | Fallback on `None` or `Err`, built in advance.         |
| `orElse()`     | `() -> Option<T>`                  | `(E) -> Result<T, F>`                       | Fallback built only when needed.                       |
| `inspect()`    | `(T) -> void`                      | `(T) -> void`                               | Side effect, the chain is unchanged.                   |
| `inspectErr()` |                                    | `(E) -> void`                               | Side effect on the error.                              |
| `match()`      | `(T) -> U, () -> U`                | `(T) -> U, (E) -> V`                        | Handle both cases.                                     |
| `unwrapOr()`   | `T`                                | `T`                                         | The value, or a default. Ends the chain.               |
| `toOption()`   |                                    | to `Option<T>`                              | Drop the error.                                        |
| `toResult()`   | to `Result<T, E>`                  |                                             | Give absence an error.                                 |

`map()` takes a callback that returns a plain value; `flatMap()` one that returns an `Option` or a `Result`. Using `map()` with the second kind gives a nested `Option<Option<T>>` or `Result<Result<T, E>, E>`.

```php
$seq->get(0)->map(fn(int $n) => $n * 2);            // Option<int>
$seq->get(0)->flatMap(fn(int $n) => $seq->get($n)); // Option<int>, not Option<Option<int>>
```

Chaining across modules: each step can fail, and the first error stops the chain.

```php
$settings = File::readString('/app/config.json') // Result<Str, FileNotFound|…>
    ->flatMap(Json::decode(...))                   // Result<mixed, …|JsonDecodingError>
    ->flatMap(fn(array $c) => isset($c['port'])
        ? Result::ok($c)
        : Result::err(new ConfigError('Missing port')),
    )
    ->map(fn(array $c) => AppConfig::from($c))
    ->inspectErr(fn(\Throwable $e) => IO::eprintln($e->getMessage()));

$profile = $users
    ->find(fn(User $u) => $u->isAdmin())                // Option<User>
    ->toResult(new \RuntimeException('No admin found')) // Result<User, RuntimeException>
    ->flatMap(fn(User $u) => $u->loadProfile());        // Result<Profile, …>
```

## Why immutability

Rust makes mutation explicit (`mut`) and controls it with ownership. PHP objects are mutable and shared by handle, so the library makes its types immutable instead:

- **No hidden side effects.** Any code holding an object can change it; with immutable types, every operation returns a new instance.
- **No language support for controlled mutation.** PHP has no `&mut` or borrow checker. Immutability at the API level gives a comparable guarantee, as `DateTimeImmutable` does.
- **Cheap enough in PHP.** Rust can mutate in place thanks to ownership; PHP relies on reference counting and a garbage collector, where new immutable objects cost little and the code stays clearer.

The API differs from Rust where Rust mutates:

| Operation           | Rust                       | Opal                               |
| ------------------- | -------------------------- | ---------------------------------- |
| Add an element      | `vec.push(item)`, in place | `$seq->add($item)`, a new Sequence |
| Concatenate strings | `s1.push_str(&s2)`         | `$s1->append($s2)`, a new Str      |

The price is memory: more copies. Clarity and safety usually come first in PHP, but keep it in mind for hot paths over large collections.

## The exception: mutable handles for OS resources

Some objects wrap an OS resource that has state of its own: a file descriptor, a running process. Making them immutable would cost:

- **TOCTOU races**: opening and closing the file for each operation leaves a window for race conditions;
- **no streaming**: without a handle that stays open, the only option is to load whole files in memory;
- **a leaky abstraction**: an "immutable" object that reopens the same resource on each call hides what really happens.

So the library has two tiers:

|                               | Configuration (immutable)            | OS resource (mutable) |
| ----------------------------- | ------------------------------------ | --------------------- |
| [Process](./process.md)       | `Command`, `ProcessBuilder`          | `Process`             |
| [Filesystem](./filesystem.md) | `Directory`, `Link` (static methods) | `File` (open handle)  |

`Command` builds its configuration immutably: each `withArg()` returns a new instance. `Directory` and `Link` only have static methods, and `Permissions` is a plain value. `Process` wraps a running program and its pipes, `File` an open descriptor with its position.

`File` has an explicit `close()` and a `__destruct()` as a safety net: `fclose()` does not block, so a forgotten handle is closed when the object is collected.

`Process` has no destructor on purpose: `proc_close()` blocks until the program ends, so a destructor would stall the garbage collector on any long-running child. Prefer `Command::run()`, which handles the whole lifecycle and returns an `Output`, to `Command::spawn()` when you do not need to talk to the program. After `spawn()`, call `Process::close()` yourself, usually in a `finally` after `wait()`.

Value types (`Str`, `Integer`, `Sequence`, `Metadata`, `Permissions`, `FileTimes`…) are `final readonly class` with `@psalm-immutable`. Resource wrappers (`File`, `Process`) are `final class` without immutability annotations, which matches what they are.
