# Str

`Str` is an immutable UTF-8 string. Opal uses it for all the text it returns (file content, command output, formatted messages). Wrap a `string` with `Str::from()`, get it back with `toString()`; `Str` is `Stringable`, so `echo` and interpolation work.

`Str::from()` neither validates nor converts the input: it trusts the caller to pass UTF-8. Check with `isValidUtf8()`, convert with `forceUtf8()`. No Unicode normalization is applied unless you call `normalize()`.

Sizes, positions and lengths count code points, not grapheme clusters or bytes: `Str::from('été')->size()` is 3, `byteSize()` is 5. A position or length argument is an `int<0, max>` checked by Psalm (`int<1, max>` for `wrap()`); a text argument accepts `string` or `Str`. Regex methods take a PCRE pattern with delimiters (`'/\d+/'`) and add the `u` modifier when it is missing; a pattern PCRE refuses, `''` included, gives `Err(RegexError)`.

## Create and compare

| Method                 | Returns  | Notes                          |
| ---------------------- | -------- | ------------------------------ |
| `Str::from(string $s)` | `Str`    | No validation, no conversion.  |
| `Str::new()`           | `Str`    | Empty.                         |
| `toString()`           | `string` |                                |
| `size()`               | `int`    | Code points.                   |
| `byteSize()`           | `int`    | Bytes.                         |
| `isEmpty()`            | `bool`   |                                |
| `eq(string $other)`    | `bool`   | Compares the bytes with `===`. |

## Read

| Method                                                    | Returns                                        | Notes                                                                           |
| --------------------------------------------------------- | ---------------------------------------------- | ------------------------------------------------------------------------------- |
| `get(int $i)`                                             | `Option<Char>`                                 | `None` if out of bounds.                                                        |
| `getRange(int $start, int $length)`                       | `Option<Str>`                                  | `None` if `$start >= size()`. `$length` is cut at the end of the string.        |
| `find(string $needle)`                                    | `Option<int>`                                  | Position of the first occurrence. `find('')` is `Some(0)`.                      |
| `contains(string $s)`, `startsWith(...)`, `endsWith(...)` | `bool`                                         | `true` for `''`.                                                                |
| `chars()`                                                 | `Sequence<Char>`                               | One per code point: a decomposed `é` (NFD) gives two.                           |
| `bytes()`                                                 | `Sequence<int>`                                | Byte values.                                                                    |
| `lines()`                                                 | `Sequence<Str>`                                | Splits on `\n`, `\r\n` and `\r`. A trailing line break gives a last empty line. |
| `split(string $delimiter)`                                | `Sequence<Str>`                                | `split('')` gives the characters.                                               |
| `splitAt(int $i)`                                         | `Pair<Str, Str>`                               | Before and from `$i`. An `$i` past the end splits at `size()`.                  |
| `splitWhitespace()`                                       | `Sequence<Str>`                                | Splits on Unicode whitespace, drops empty parts.                                |
| `matches(string $pattern)`                                | `Result<Sequence<Str>, RegexError>`            | Every match.                                                                    |
| `matchIndices(string $pattern)`                           | `Result<Sequence<Pair<int, Str>>, RegexError>` | Position and text of every match.                                               |

## Change

| Method                                              | Returns                   | Notes                                                                                                                                                                    |
| --------------------------------------------------- | ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `append(string $s)`, `prepend(...)`                 | `Str`                     |                                                                                                                                                                          |
| `insertAt(int $i, string $s)`                       | `Str`                     | `$i = size()` appends. Unchanged if `$i > size()`.                                                                                                                       |
| `removeAt(int $i)`                                  | `Str`                     | Unchanged if out of bounds.                                                                                                                                              |
| `replace(string $search, string $replace)`          | `Str`                     | Every literal occurrence. Unchanged if `$search` is `''`.                                                                                                                |
| `replaceRange(int $start, int $length, string $s)`  | `Str`                     | Unchanged if `$start > size()`.                                                                                                                                          |
| `replaceRegex(string $pattern, string $replace)`    | `Result<Str, RegexError>` |                                                                                                                                                                          |
| `removeMatches(string $pattern)`                    | `Result<Str, RegexError>` |                                                                                                                                                                          |
| `take(int $n)`, `truncate(int $n)`                  | `Str`                     | The first `$n` characters.                                                                                                                                               |
| `skip(int $n)`                                      | `Str`                     | All but the first `$n` characters.                                                                                                                                       |
| `stripPrefix(string $s)`, `stripSuffix(...)`        | `Str`                     | Unchanged if absent.                                                                                                                                                     |
| `padStart(int $length, string $pad)`, `padEnd(...)` | `Str`                     | Pads to `$length` characters. Unchanged if already that long or if `$pad` is `''`.                                                                                       |
| `trim()`, `trimStart()`, `trimEnd()`                | `Str`                     | Unicode whitespace, plus zero-width characters (U+200B to U+200D) and BOM (U+FEFF).                                                                                      |
| `repeat(int $n)`                                    | `Str`                     |                                                                                                                                                                          |
| `wrap(int $width, string\|Str $break = "\n")`       | `Str`                     | Breaks between words and cuts words longer than `$width`. Runs of whitespace, line breaks included, become one space. With `$width` ≤ 3, cuts every `$width` characters. |
| `toLowercase()`, `toUppercase()`                    | `Str`                     |                                                                                                                                                                          |
| `map(callable(string): string)`                     | `Str`                     |                                                                                                                                                                          |
| `clear()`                                           | `Str`                     | Empty.                                                                                                                                                                   |

## Encoding

| Method                            | Returns                                                                       | Notes                                                                  |
| --------------------------------- | ----------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `normalize(string $form = 'NFC')` | `Result<Str, NormalizationError>`                                             | `$form` is `'NFC'\|'NFD'\|'NFKC'\|'NFKD'`, checked by Psalm.           |
| `isValidUtf8()`                   | `bool`                                                                        |                                                                        |
| `forceUtf8(?string $from = null)` | `Result<Str, InvalidSourceCharacters\|InvalidUTF8Sequences\|UnknownEncoding>` | See below.                                                             |
| `escapeUnicode()`                 | `Str`                                                                         | Every character as `\u{hex}`: `Café` gives `\u{43}\u{61}\u{66}\u{e9}`. |
| `escapeDebug()`                   | `Str`                                                                         | Same, but keeps printable ASCII (32 to 126): `Café` gives `Caf\u{e9}`. |

Both escape methods write invalid UTF-8 as `\u{fffd}`.

`forceUtf8()` converts with `mb_convert_encoding()` and strips a UTF-8 BOM. Without `$from`, it detects the encoding among UTF-8, ASCII, ISO-8859-1, Windows-1252, ISO-8859-15, Windows-1251, ISO-8859-2, ISO-8859-5, ISO-8859-9, Shift_JIS and GB2312; pass `$from` when you know it. A string that is not valid in the source encoding returns `Err(InvalidSourceCharacters)`: nothing is replaced silently. An encoding name that mbstring does not know returns `Err(UnknownEncoding)`.

## Parse

| Method         | Returns                     | Notes                                                                                                 |
| -------------- | --------------------------- | ----------------------------------------------------------------------------------------------------- |
| `parseInt()`   | `Result<int, ParseError>`   | Digits with an optional sign; leading zeros allowed. `Err` on overflow.                               |
| `parseFloat()` | `Result<float, ParseError>` | Anything `is_numeric()` accepts, scientific notation included. `Err` if the value overflows to `INF`. |
| `parseBool()`  | `Result<bool, ParseError>`  | `true`/`1` and `false`/`0`, case-insensitive.                                                         |

The parsers return native types: compose with `Integer::from(...)` or `Double::from(...)` for the math toolboxes.

## Inspect

All of these return `false` on an empty string, except `isAscii()`, which returns `true`. The `IntlChar` checks also return `false` on invalid UTF-8.

| Method                                                                                                                                    | Checks every character with                                               |
| ----------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| `isNumeric()`                                                                                                                             | The whole string with `is_numeric()`: `'42'`, `'-0.5'`, `'1e5'`.          |
| `isAscii()`                                                                                                                               | Byte below 128.                                                           |
| `isAsciiAlphabetic()`, `isAsciiAlphanumeric()`, `isAsciiDigit()`, `isAsciiWhitespace()`                                                   | `ctype_*`: ASCII only. `isAsciiDigit()` rejects signs and decimal points. |
| `isAlphabetic()`, `isAlphanumeric()`, `isDigit()`, `isWhitespace()`, `isPunctuation()`, `isControl()`, `isPrintable()`, `isHexadecimal()` | `IntlChar`, per code point, like [`Char`](./char.md).                     |
| `isLowercase()`, `isUppercase()`                                                                                                          | Equality with `mb_strtolower()` / `mb_strtoupper()`.                      |

`isAscii*()` accept only ASCII characters, `is*()` any Unicode character of the class: `Str::from('café')->isAsciiAlphabetic()` is `false`, `isAlphabetic()` is `true`.

## Examples

Parse a `key=value` line:

```php
use Opal\Type\Str;

$line = Str::from('  timeout = 30  ')->trim();
$value = $line
    ->find('=')
    ->map(fn(int $pos) => $line->skip($pos + 1)->trim()) // Some(Str('30'))
    ->toResult(new ConfigError('Missing "="'))
    ->flatMap(fn(Str $v) => $v->parseInt());              // Ok(30)
```

Clean up user input:

```php
$slug = Str::from($title)
    ->normalize('NFKD')
    ->flatMap(fn(Str $s) => $s->removeMatches('/\p{Mn}/'))     // drop the accents
    ->flatMap(fn(Str $s) => $s->toLowercase()->replaceRegex('/[^a-z0-9]+/', '-'))
    ->map(fn(Str $s) => $s
        ->trim()
        ->stripPrefix('-')
        ->stripSuffix('-'));
// 'Été à Paris' gives Ok(Str('ete-a-paris'))
```

Read a file in a legacy encoding:

```php
$text = File::readString('export.csv')
    ->flatMap(fn(Str $raw) => $raw->forceUtf8('Windows-1252'))
    ->map(fn(Str $utf8) => $utf8->lines());
```

Format a table column:

```php
Str::from('42')->padStart(6, ' ');   // '    42'
Str::from('Total')->padEnd(8, '.');  // 'Total...'
```

Find every match with its position:

```php
Str::from('apple banana apple')->matchIndices('/apple/');
// Ok(Sequence [Pair(0, Str('apple')), Pair(13, Str('apple'))])
```
