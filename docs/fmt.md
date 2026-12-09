# Fmt

`{}` formatting, after Rust's `format!`. `IO::println()` and the other [`IO`](./io.md) writers use it when they receive arguments.

| Method                                          | Returns                    | Notes                                                              |
| ----------------------------------------------- | -------------------------- | ------------------------------------------------------------------ |
| `Fmt::str(string $template, mixed ...$args)`    | `Str`                      | Throws `FormatError`.                                              |
| `Fmt::tryStr(string $template, mixed ...$args)` | `Result<Str, FormatError>` | For templates that come from outside the code, such as user input. |

`str()` throws because a wrong literal template is a bug in the calling code, not a runtime condition: [design.md](./design.md#throw-or-return-a-result) explains the rule.

## Template

| Syntax     | Replaced by                                             |
| ---------- | ------------------------------------------------------- |
| `{}`       | The next positional argument.                           |
| `{name}`   | The named argument `name:`. `name` is a PHP identifier. |
| `{{`, `}}` | `{`, `}`                                                |

Braces around anything other than an identifier are text: `{"a": 1}` and `{ x }` need no escaping. The template is read once: a value that contains braces is inserted as is, never parsed. Positional arguments beyond the placeholders are ignored.

`template` is the name of the first parameter of `Fmt` and of the [`IO`](./io.md) writers: PHP refuses it as a named argument, so a `{template}` placeholder cannot be filled.

## Arguments

| Argument                                                   | Written as        |
| ---------------------------------------------------------- | ----------------- |
| `\Stringable`: `Str`, `Path`, `Char`, `Integer`, `Double`… | `__toString()`    |
| `string`, `int`, `float`                                   | Cast to string.   |
| `bool`                                                     | `true` or `false` |
| `null`                                                     | `null`            |
| Anything else (array, object without `__toString()`)       | `FormatError`     |

A placeholder without its argument also gives a `FormatError`: `{}` beyond the positional arguments, or `{name}` without `name:`.

## Examples

```php
use Opal\Fmt\Fmt;
use Opal\Filesystem\Path;

Fmt::str('Hello, {}!', 'Alice');                                // Str('Hello, Alice!')
Fmt::str('{host}:{port}/{db}', host: 'localhost', port: 5432, db: 'app'); // Str('localhost:5432/app')
Fmt::str('{} at {place}', 'Meeting', place: 'Paris');           // Str('Meeting at Paris')
Fmt::str('Config: {}', Path::from('/etc/app.conf'));             // Str('Config: /etc/app.conf')
Fmt::str('Use {{}} as a placeholder');                          // Str('Use {} as a placeholder')
Fmt::str('{"id": {}}', 7);                                      // Str('{"id": 7}')

Fmt::str('{} and {}', 'only one');       // throws FormatError
Fmt::str('Hi {nmae}', name: 'Alice');    // throws FormatError
Fmt::tryStr('{} and {}', 'only one');    // Err(FormatError)
Fmt::tryStr($userTemplate, ...$values)->unwrapOr(Str::from('Invalid template'));
```
