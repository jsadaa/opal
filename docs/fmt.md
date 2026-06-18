# Fmt (Formatting)

String formatting with positional and named placeholders, inspired by Rust's `format!` macro. Returns `Str` instances. Used internally by [`IO::println`](./io.md) and friends.

## Table of Contents

- [Formatting](#formatting)
- [Argument Resolution](#argument-resolution)
- [Throwing vs Result variants](#throwing-vs-result-variants)

## Formatting

### Fmt::str()

Formats a string template with positional or named arguments. Returns a new `Str` instance.

```php
// Positional placeholders — {} consumes arguments in order
$greeting = Fmt::str('Hello, {}!', 'Alice');
// Str('Hello, Alice!')

$sum = Fmt::str('{} + {} = {}', 1, 2, 3);
// Str('1 + 2 = 3')

// Named placeholders — via PHP 8.3 named arguments
$dsn = Fmt::str('{host}:{port}/{db}', host: 'localhost', port: 5432, db: 'myapp');
// Str('localhost:5432/myapp')

// Mix positional and named
$log = Fmt::str('{} at {location}', 'Event', location: 'Paris');
// Str('Event at Paris')

// Stringable objects resolved via __toString()
$path = Fmt::str('Config: {}', Path::of('/etc/app.conf'));
// Str('Config: /etc/app.conf')

// Escaped braces
$tpl = Fmt::str('Use {{}} for placeholders');
// Str('Use {} for placeholders')
```

## Argument Resolution

| Argument type                                       | Resolution              |
| --------------------------------------------------- | ----------------------- |
| `\Stringable` (Str, Path, Char, Integer, Double...) | Calls `__toString()`    |
| `string`, `int`, `float`                            | Cast to string          |
| `bool`                                              | `'true'` or `'false'`   |
| `null`                                              | `'null'`                |
| Other                                               | `FormatError` exception |

All library types implement `\Stringable` and work directly:

```php
Fmt::str('Count: {}', Integer::of(42));
// Str('Count: 42')

Fmt::str('Ratio: {}', Double::of(3.14));
// Str('Ratio: 3.14')

Fmt::str('Path: {}', Path::of('/tmp'));
// Str('Path: /tmp')
```

## Result-Based Formatting

### Fmt::tryStr()

Same behavior as `Fmt::str()` but returns `Result<Str, FormatError>` instead of throwing. Use this when the format template or arguments may be invalid at runtime (e.g., user-provided templates).

```php
// Safe formatting — returns Result
$result = Fmt::tryStr('Hello, {}!', 'Alice');
// Result::ok(Str('Hello, Alice!'))

$result = Fmt::tryStr('{} and {}', 'only one');
// Result::err(FormatError)

// Useful for user-provided templates
$output = Fmt::tryStr($userTemplate, ...$args)
    ->unwrapOr(Str::of('Invalid format'));
```

## Throwing vs Result variants

`Fmt::str()` throws `FormatError` for convenience when templates are known at compile time. Use `Fmt::tryStr()` when errors should be handled as values.

```php
// Not enough positional arguments
Fmt::str('{} and {}', 'only one');
// throws FormatError

// Non-Stringable object
Fmt::str('{}', new \stdClass());
// throws FormatError
```

## Integration with IO

The `IO` module uses `Fmt::tryStr()` internally when format arguments are provided, converting format errors into `WriteFailed` errors in the returned `Result`:

```php
IO::println('Hello, {}!', 'world');
// Result::ok(Unit) — equivalent to IO::println(Fmt::str('Hello, {}!', 'world'))
```

See [IO Documentation](./io.md) for details.
