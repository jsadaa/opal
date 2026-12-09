# Char

`Char` is an immutable Unicode character: exactly one code point, not a grapheme cluster. A visible character built from several code points (combining accents, emoji with modifiers) cannot be a `Char`: use [`Str`](./str.md). `Str::get()` and `Str::chars()` return Chars.

Classification goes through `IntlChar` (ICU), so it covers all of Unicode.

| Method                                            | Returns                          | Notes                                                                                      |
| ------------------------------------------------- | -------------------------------- | ------------------------------------------------------------------------------------------ |
| `Char::from(string $s)`                           | `Char`                           | For a literal. Throws `InvalidCharacter` unless `$s` is exactly one valid UTF-8 character. |
| `Char::tryFrom(string $s)`                        | `Result<Char, InvalidCharacter>` | For input: `Err` instead of throwing.                                                      |
| `Char::fromDigit(int $d)`                         | `Char`                           | `'0'` to `'9'`. `$d` is `int<0, 9>`, checked by Psalm.                                     |
| `toString()`                                      | `string`                         | `Char` is also `Stringable`.                                                               |
| `toUppercase()`, `toLowercase()`                  | `Char`                           | One code point to one: `ß` stays `ß`, where `Str::toUppercase()` gives `SS`.               |
| `isAscii()`                                       | `bool`                           | Code point below 128.                                                                      |
| `isAlphabetic()`, `isDigit()`, `isAlphanumeric()` | `bool`                           | Unicode letters and digits: `é`, `中` and `٣` (U+0663) count.                              |
| `isLowercase()`, `isUppercase()`                  | `bool`                           |                                                                                            |
| `isWhitespace()`                                  | `bool`                           | ICU definition, see below.                                                                 |
| `isPunctuation()`, `isControl()`, `isPrintable()` | `bool`                           |                                                                                            |
| `isHexadecimal()`                                 | `bool`                           | `0-9`, `a-f`, `A-F`.                                                                       |

`isWhitespace()` follows ICU and Java: space, tab, line feed, carriage return and the Unicode space separators (em space U+2003…) are whitespace; the no-break spaces U+00A0 and U+FEFF are not, because they exist to prevent a line break.

## Examples

```php
use Opal\Type\Char;

Char::from('é')->isAlphabetic();    // true
Char::from('É')->toLowercase();     // Char('é')
Char::from("\u{00A0}")->isWhitespace(); // false
Char::fromDigit(7)->toString();     // '7'

Char::from('ab');    // throws InvalidCharacter
Char::tryFrom('ab'); // Err(InvalidCharacter)
```

Count the uppercase letters of a word:

```php
use Opal\Type\Str;

Str::from('HeLLo')
    ->chars()
    ->filter(fn(Char $c) => $c->isUppercase())
    ->size(); // 3
```
