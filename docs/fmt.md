# Fmt (Formatting)

The `Fmt` class provides string formatting with positional and named placeholders, inspired by Rust's `format!` macro. It returns `Str` instances for seamless integration with the rest of the library.

## Table of Contents

- [Formatting](#formatting)
- [Argument Resolution](#argument-resolution)
- [Error Cases](#error-cases)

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

| Argument type | Resolution |
|---|---|
| `\Stringable` (Str, Path, Char, Integer, Double...) | Calls `__toString()` |
| `string`, `int`, `float` | Cast to string |
| `bool` | `'true'` or `'false'` |
| `null` | `'null'` |
| Other | `FormatError` exception |

All library types implement `\Stringable` and work directly:

```php
Fmt::str('Count: {}', Integer::of(42));
// Str('Count: 42')

Fmt::str('Ratio: {}', Double::of(3.14));
// Str('Ratio: 3.14')

Fmt::str('Path: {}', Path::of('/tmp'));
// Str('Path: /tmp')
```

## Error Cases

```php
// Not enough positional arguments
Fmt::str('{} and {}', 'only one');
// throws FormatError

// Non-Stringable object
Fmt::str('{}', new \stdClass());
// throws FormatError
```

## Integration with IO

The `IO` module uses `Fmt::str()` internally when format arguments are provided:

```php
IO::println('Hello, {}!', 'world');
// Equivalent to: IO::println(Fmt::str('Hello, {}!', 'world'))
```

See [IO Documentation](./io.md) for details.
