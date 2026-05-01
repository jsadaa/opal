# Str

Immutable UTF-8 string type. `Str` is the primary wrapper type in Opal — used throughout the library for text (file content, command output, formatted messages).

**When to use `Str` vs native `string`:** Module APIs that produce text (`File::readAll()`, `Command::output()`, `Fmt::str()`) return `Str`. For simple string constants or interop with PHP functions, native `string` works fine — call `->toString()` to exit the `Str` world, or `Str::of()` to enter it.

## Table of Contents

- [Creation](#creation)
- [Basic Operations](#basic-operations)
- [Modification](#modification)
- [Transformation](#transformation)
- [Extraction](#extraction)
- [Searching](#searching)
- [Padding and Trimming](#padding-and-trimming)
- [Splitting](#splitting)
- [Stripping](#stripping)
- [Parsing](#parsing)
- [UTF-8 Handling](#utf-8-handling)
- [Inspection](#inspection)
- [Wrapping](#wrapping)
- [Comparison](#comparison)
- [Error Handling](#error-handling)

## Creation

### From String

```php
$str = Str::of('Hello world');
```

**Notes:**

- `Str::of()` performs zero validation and zero encoding conversion. It trusts the caller to provide a valid UTF-8 string. Use `Str::isValidUtf8()` to check validity or `Str::forceUtf8()` to convert from another encoding.

- This does not apply unicode normalization by default. See `Str::normalize()` for handling normalized Unicode text.

### Empty String

```php
$emptyStr = Str::new();

// Or clear an existing one
$emptyStr = Str::of('Hello')->clear();
```

## Basic Operations

### Length

Returns the number of Unicode characters in the string.

```php
$str = Str::of('Hello');
$length = $str->size(); // 5

$utf8Str = Str::of('été');
$length = $utf8Str->size(); // 3 (counts characters, not bytes)
```

For the byte length, use `byteSize()`:

```php
$str = Str::of('été');
$bytes = $str->byteSize(); // 5 (UTF-8 bytes)
```

**Note:** `size()` counts Unicode codepoints, not grapheme clusters. The count may vary depending on the normalization form used. See `Str::normalize()`.

### Is Empty

Checks if the string is empty.

```php
$str = Str::of('Hello');
$isEmpty = $str->isEmpty(); // false

$emptyStr = Str::new();
$isEmpty = $emptyStr->isEmpty(); // true
```

### String Representation

Returns the raw UTF-8 string.

```php
$str = Str::of('Hello');
echo $str; // Outputs: Hello
```

### To String

Returns the underlying string value.

```php
$str = Str::of('Hello');
$string = $str->toString(); // 'Hello'
```

## Modification

### Insert At

Inserts a string at the specified character position. Valid offsets are `0` to `size()` inclusive (`size()` appends at the end). If the offset is out of bounds, the string is returned unchanged.

```php
$str = Str::of('Hello World');
$newStr = $str->insertAt(5, Str::of(', beautiful')); // 'Hello, beautiful World'

$str = Str::of('Hello World');
$newStr = $str->insertAt(5, ', magic'); // 'Hello, magic World'

$str->insertAt(-1, '!');   // 'Hello World' (unchanged)
$str->insertAt(1000, '!'); // 'Hello World' (unchanged)
```

### Append

Appends the content of another Str instance to the end of this string.

```php
$str1 = Str::of('Hello');
$str2 = Str::of(' World');
$combined = $str1->append($str2); // 'Hello World'
```

### Prepend

Prepends the content of another Str instance to the beginning of this string.

```php
$str1 = Str::of('World');
$str2 = Str::of('Hello ');
$combined = $str1->prepend($str2); // 'Hello World'
```

### Remove At

Removes the character at the specified index. If the index is out of bounds (`< 0` or `>= size()`), the string is returned unchanged.

```php
$str = Str::of('Hello');
$modified = $str->removeAt(1); // 'Hllo' (removes the 'e')

$str->removeAt(-1);   // 'Hello' (unchanged)
$str->removeAt(1000); // 'Hello' (unchanged)
```

### Remove Matches

Removes all characters matching the regex pattern.

```php
$str = Str::of('Hello123World456');
$noNumbers = $str->removeMatches('/\d+/'); // 'HelloWorld'
```

**Note:** The pattern is automatically adjusted to support UTF-8 if necessary.

### Truncate

Truncates the string to the specified length. A length of `0` returns an empty string. A length greater than or equal to `size()` is a no-op. A negative length leaves the string unchanged.

```php
$str = Str::of('Hello World');
$truncated = $str->truncate(5); // 'Hello'

$str->truncate(0);  // ''
$str->truncate(99); // 'Hello World' (unchanged)
$str->truncate(-1); // 'Hello World' (unchanged)
```

### Take

Returns a new string containing the first `n` characters of the current string.

```php
$str = Str::of('Hello World');
$taken = $str->take(5); // 'Hello'

$str->take(0);  // ''
$str->take(99); // 'Hello World' (entire string)
$str->take(-1); // 'Hello World' (unchanged)
```

**Note:** A length of `0` returns an empty string. A length greater than the string length returns the entire string. A negative length leaves the string unchanged.

### Skip

Returns a new string with the first `n` characters removed.

```php
$str = Str::of('Hello World');
$skipped = $str->skip(6); // 'World'
```

**Note:** If `length` is less than or equal to zero, an unchanged string is returned. If `length` is greater than the string length, an empty string is returned.

### Replace

Replaces all occurrences of a literal substring with another substring.

```php
$str = Str::of('Hello World');
$replaced = $str->replace(Str::of('World'), Str::of('PHP')); // 'Hello PHP'
```

### Replace Regex

Replaces all matches of a regex pattern with a replacement string. Returns `Result<Str, RegexError>`.

```php
$str = Str::of('Hello 123 World 456');
$result = $str->replaceRegex('/\d+/', 'X'); // Result::ok(Str::of('Hello X World X'))

// Invalid pattern returns an error
$result = $str->replaceRegex('/invalid[/', 'X'); // Result::err(RegexError(...))
```

**Note:** The `u` (UTF-8) modifier is automatically added to regex patterns if not already present.

### Replace Range

Replaces a range of characters with a new substring. Returns the string unchanged if `$start` is out of `[0, size()]` or `$length` is negative.

```php
$str = Str::of('Hello World');
$replaced = $str->replaceRange(6, 5, 'PHP'); // 'Hello PHP'

$str->replaceRange(-1, 2, 'X');  // 'Hello World' (unchanged)
$str->replaceRange(100, 2, 'X'); // 'Hello World' (unchanged)
$str->replaceRange(0, -1, 'X');  // 'Hello World' (unchanged)
```

## Transformation

### To Lowercase

Converts the string to lowercase.

```php
$str = Str::of('Hello World');
$lower = $str->toLowercase(); // 'hello world'
```

### To Uppercase

Converts the string to uppercase.

```php
$str = Str::of('Hello World');
$upper = $str->toUppercase(); // 'HELLO WORLD'
```

### Normalize

Normalizes the string according to Unicode normalization forms.

```php
// Composite character 'é' normalized to 'e' + combining accent
$str = Str::of('café');
$normalized = $str->normalize('NFD')->unwrap();

// By default uses NFC (canonical composition)
$normalized = $str->normalize()->unwrap(); // 'café' (with é as a single character)
```

**Supported forms:**
- `NFC`: Canonical Decomposition, followed by Canonical Composition (default)
- `NFD`: Canonical Decomposition
- `NFKC`: Compatibility Decomposition, followed by Canonical Composition
- `NFKD`: Compatibility Decomposition

### Escape Unicode

Escapes all characters to `\u{XXXX}` Unicode escape sequences.

```php
$str = Str::of('Café');
$escaped = $str->escapeUnicode(); // '\u{0043}\u{0061}\u{0066}\u{00e9}'
```

### Escape Debug

Escapes non-ASCII-printable characters to `\u{XXXX}` sequences, keeping ASCII printable characters as-is. Useful for debug output.

```php
$str = Str::of('Café');
$escaped = $str->escapeDebug(); // 'Caf\u{00e9}'

$str = Str::of("Hello\tWorld");
$escaped = $str->escapeDebug(); // 'Hello\u{0009}World'
```

### Repeat

Repeats the string a specified number of times.

```php
$str = Str::of('abc');
$repeated = $str->repeat(3); // 'abcabcabc'
```

## Extraction

### Get

Gets the character at the specified index. Returns `Option<Str>`.

```php
$str = Str::of('Hello');
$char = $str->get(1); // Option::some('e')
$outOfBounds = $str->get(10); // Option::none()

// Chaining: get character and transform
$upper = Str::of('hello')->get(0)
    ->map(fn(Str $c) => $c->toUppercase()); // Option::some(Str::of('H'))

// Default value
$safe = Str::of('')->get(0)->unwrapOr(Str::of('?')); // Str::of('?')
```

### Get Range

Gets a substring from the specified start position with the given length. Returns `None` if `$start` is out of `[0, size())` or `$length` is negative; otherwise the length is clamped if it would exceed the string boundary.

```php
$str = Str::of('Hello World');
$range = $str->getRange(0, 5); // Option::some('Hello')
$outOfBounds = $str->getRange(20, 5); // Option::none()
$negative = $str->getRange(0, -1); // Option::none()
```

### Bytes

Converts the string to a Sequence of bytes (integers representing byte values).

```php
$str = Str::of('AB');
$bytes = $str->bytes(); // Sequence [65, 66]

$str = Str::of('é'); // UTF-8 multi-byte character
$bytes = $str->bytes(); // Sequence [195, 169] (UTF-8 representation of é)
```

### Chars

Converts the string to a Sequence of individual characters (each as a string).

```php
$str = Str::of('hello');
$chars = $str->chars(); // Sequence ["h", "e", "l", "l", "o"]

$str = Str::of('😀😀😀'); // UTF-8 multi-byte characters
$chars = $str->chars(); // Sequence ["😀", "😀", "😀"] (properly handles UTF-8)
```

**Note:** This method splits by Unicode code points, so characters in decomposed form will be split into multiple code points.

```php
$nfc = Str::of('é')->normalize('NFC')->unwrap()->chars()->size(); // 1 "é" in composed form
$nfd = Str::of('é')->normalize('NFD')->unwrap()->chars()->size(); // 2 "é" in decomposed form : "e" + "́"
```

### Lines

Splits the string into lines, returning a Sequence of Str instances.

```php
$str = Str::of("Line 1\nLine 2\nLine 3");
$lines = $str->lines(); // Sequence of Str with ["Line 1", "Line 2", "Line 3"]
```

## Searching

### Contains

Checks if the string contains the given substring.

```php
$str = Str::of('Hello World');
$contains = $str->contains('World'); // true
$contains = $str->contains('PHP'); // false
```

**Note:** `contains('')` returns `true` for any string, consistent with the mathematical convention that the empty string is a substring of every string.

### Starts With

Checks if the string starts with the given prefix.

```php
$str = Str::of('Hello World');
$startsWith = $str->startsWith('Hello'); // true
$startsWith = $str->startsWith('World'); // false
```

**Note:** `startsWith('')` returns `true` for any string.

### Ends With

Checks if the string ends with the given suffix.

```php
$str = Str::of('Hello World');
$endsWith = $str->endsWith('World'); // true
$endsWith = $str->endsWith('Hello'); // false
```

**Note:** `endsWith('')` returns `true` for any string.

### Find

Finds the index of the first occurrence of a substring. Returns `Option<int>`.

```php
$str = Str::of('Hello World');
$index = $str->find('World'); // Option::some(6)
$notFound = $str->find('PHP'); // Option::none()

// Chaining: find position, then extract substring
$after = Str::of('key=value')->find('=')
    ->map(fn(int $pos) => Str::of('key=value')->skip($pos + 1));
    // Option::some(Str::of('value'))
```

**Note:** `find('')` returns `Option::some(0)` for any string, consistent with the convention that the empty string is found at position 0.

### Matches

Checks if the string matches the given regex pattern.

```php
$str = Str::of('Hello123');
$matches = $str->matches('/^[A-Za-z]+\d+$/'); // true
$matches = $str->matches('/^\d+$/'); // false
```

### Match Indices

Finds all matches of a regex pattern and returns their positions.

```php
$str = Str::of('apple banana apple cherry');
$indices = $str->matchIndices('/apple/');
// Sequence<Pair<int, Str>> : [Pair(0, "apple"), Pair(13, "apple")]

$indices->get(0)->unwrap()->first();  // 0 -- position
$indices->get(0)->unwrap()->second(); // Str::of("apple") -- match
```

**Note:** Each match is returned as a `Pair<int, Str>` where `first()` is the character position and `second()` is the matched substring.

## Padding and Trimming

### Pad Start

Pads the string to the specified length with the given pad string at the start.

```php
$str = Str::of('42');
$padded = $str->padStart(5, '0'); // '00042'
```

### Pad End

Pads the string to the specified length with the given pad string at the end.

```php
$str = Str::of('Hello');
$padded = $str->padEnd(10, '.'); // 'Hello.....'
```

### Trim

Removes whitespace from both ends of the string, including Unicode separators, zero-width characters (U+200B-U+200D), and BOM (U+FEFF).

```php
$str = Str::of('  Hello World  ');
$trimmed = $str->trim(); // 'Hello World'

$str = Str::of("\u{FEFF}Hello\u{200B}");
$trimmed = $str->trim(); // 'Hello'
```

### Trim Start

Removes whitespace from the start of the string.

```php
$str = Str::of('  Hello World  ');
$trimmed = $str->trimStart(); // 'Hello World  '
```

### Trim End

Removes whitespace from the end of the string.

```php
$str = Str::of('  Hello World  ');
$trimmed = $str->trimEnd(); // '  Hello World'
```

## Splitting

### Split

Splits the string into a Sequence of Str instances using the given delimiter.

```php
$str = Str::of('apple,banana,cherry');
$parts = $str->split(','); // Sequence of Str with ['apple', 'banana', 'cherry']

$str = Str::of('Hello');
$chars = $str->split(''); // Sequence of Str with ['H', 'e', 'l', 'l', 'o']
```

### Split At

Splits the string into two substrings at the given index. Returns a `Pair<Str, Str>` — the part before the index, and the part from the index onwards. The index is clamped to `[0, size()]`; `first . second` always equals the original string.

```php
$pair = Str::of('Hello World')->splitAt(5);
$pair->first()->toString();  // 'Hello'
$pair->second()->toString(); // ' World'

Str::of('Hello')->splitAt(-1);   // Pair('', 'Hello')
Str::of('Hello')->splitAt(1000); // Pair('Hello', '')
```

### Split Whitespace

Splits the string into a Sequence of Str instances at whitespace characters.

```php
$str = Str::of('Hello World  Test');
$words = $str->splitWhitespace(); // Sequence of Str with ['Hello', 'World', 'Test']
```

## Stripping

### Strip Prefix

Removes the given prefix from the beginning of the string if it exists.

```php
$str = Str::of('HelloWorld');
$stripped = $str->stripPrefix('Hello'); // 'World'
$unchanged = $str->stripPrefix('World'); // 'HelloWorld' (unchanged)
```

### Strip Suffix

Removes the given suffix from the end of the string if it exists.

```php
$str = Str::of('HelloWorld');
$stripped = $str->stripSuffix('World'); // 'Hello'
$unchanged = $str->stripSuffix('Hello'); // 'HelloWorld' (unchanged)
```

## Parsing

### Parse Int

Parses the string as a native PHP `int`. Returns `Result<int, ParseError>`. Compose with `Integer::of(...)` to enter the math toolbox.

```php
$str = Str::of('123');
$result = $str->parseInt(); // Result::ok(123)

$str = Str::of('abc');
$result = $str->parseInt(); // Result::err(ParseError(...))

// Direct arithmetic with native int
$doubled = Str::of('21')
    ->parseInt()
    ->map(fn(int $n) => $n * 2); // Result::ok(42)

// Bridge to Integer for advanced math
$wrapped = Str::of('100')
    ->parseInt()
    ->map(Integer::of(...))
    ->flatMap(fn(Integer $n) => $n->div(2)); // Result::ok(Integer::of(50))
```

### Parse Float

Parses the string as a native PHP `float`. Returns `Result<float, ParseError>`. Compose with `Double::of(...)` to enter the math toolbox.

```php
$str = Str::of('3.14');
$result = $str->parseFloat(); // Result::ok(3.14)

$str = Str::of('abc');
$result = $str->parseFloat(); // Result::err(ParseError(...))

// Direct arithmetic with native float
$half = Str::of('6.28')
    ->parseFloat()
    ->map(fn(float $f) => $f / 2); // Result::ok(3.14)
```

### Parse Bool

Parses the string as a boolean value.

```php
$str = Str::of('true');
$result = $str->parseBool(); // Result::ok(true)

$str = Str::of('1');
$result = $str->parseBool(); // Result::ok(true)

$str = Str::of('invalid');
$result = $str->parseBool(); // Result::err(...)
```

## UTF-8 Handling

### Is Valid UTF-8

Checks if the string is valid UTF-8.

```php
$str = Str::of('Hello');
$isValid = $str->isValidUtf8(); // true
```

### Is ASCII

Checks if the string contains only ASCII characters.

```php
$str = Str::of('Hello');
$isAscii = $str->isAscii(); // true

$str = Str::of('Café');
$isAscii = $str->isAscii(); // false
```

### Force UTF-8

Attempts to convert the string to valid UTF-8 encoding.

```php
$str = Str::of('Some text with encoding issues');
$result = $str->forceUtf8(); // Result::ok(Str) or Result::err(InvalidSourceCharacters|InvalidUTF8Sequences)

// Specify source encoding
$result = $str->forceUtf8('ISO-8859-1'); // Result::ok(Str) or Result::err(InvalidSourceCharacters|InvalidUTF8Sequences)
```

**Note:** If encoding conversion fails (invalid source characters or invalid UTF-8 sequences), the method returns a `Result::err()` instead of silently dropping characters. No data is lost silently.

Supported source encodings for auto-detection: `UTF-8`, `ASCII`, `ISO-8859-1`, `Windows-1252`, `ISO-8859-15`, `Windows-1251`, `ISO-8859-2`, `ISO-8859-5`, `ISO-8859-9`, `Shift_JIS`, `GB2312`.

## Inspection

All inspection methods return `false` for empty strings. They are organized in three tiers: string-level, ASCII-only, and Unicode-aware. The naming convention mirrors Rust's `is_ascii_*` vs `is_*` distinction.

### Is Numeric

Checks if the string represents a numeric value (integers, floats, scientific notation). String-level concept (no `Char` equivalent).

```php
Str::of('42')->isNumeric();      // true
Str::of('3.14')->isNumeric();    // true
Str::of('1e5')->isNumeric();     // true
Str::of('-0.5')->isNumeric();    // true
Str::of('abc')->isNumeric();     // false
Str::of('')->isNumeric();        // false
```

### ASCII Inspection

ASCII-only methods based on PHP's `ctype_*` functions. Fast, but reject non-ASCII characters. For Unicode-aware equivalents, see the next section.

```php
// isAsciiAlphabetic — only ASCII letters (a-z, A-Z)
Str::of('Hello')->isAsciiAlphabetic();  // true
Str::of('café')->isAsciiAlphabetic();   // false (non-ASCII é)

// isAsciiAlphanumeric — only ASCII letters and digits
Str::of('Hello123')->isAsciiAlphanumeric(); // true
Str::of('café42')->isAsciiAlphanumeric();   // false

// isAsciiDigit — only ASCII digits (0-9), rejects signs and decimals
Str::of('42')->isAsciiDigit();   // true
Str::of('-3')->isAsciiDigit();   // false

// isAsciiWhitespace — only ASCII whitespace (space, tab, newline, etc.)
Str::of(" \t\n")->isAsciiWhitespace(); // true
```

### Unicode Inspection

Unicode-aware methods consistent with `Char` (delegates to `IntlChar` per codepoint).

```php
// isAlphabetic — Unicode letters (consistent with Char::isAlphabetic)
Str::of('Hello')->isAlphabetic();    // true
Str::of('café')->isAlphabetic();     // true
Str::of('Русский')->isAlphabetic();  // true
Str::of('Hello123')->isAlphabetic(); // false

// isAlphanumeric — Unicode letters and digits
Str::of('café42')->isAlphanumeric(); // true

// isDigit — Unicode digits
Str::of('42')->isDigit();            // true

// isWhitespace — Unicode whitespace (ICU definition)
Str::of(' ')->isWhitespace();        // true

// isPunctuation — Unicode punctuation
Str::of('...!?')->isPunctuation();   // true

// isControl — Unicode control characters
Str::of("\x00\x01")->isControl();    // true

// isPrintable — Unicode printable characters
Str::of('Hello World!')->isPrintable(); // true

// isHexadecimal — hex digits (0-9, a-f, A-F)
Str::of('deadbeef')->isHexadecimal(); // true
```

### Case Inspection

Unicode-aware via `mb_strtolower` / `mb_strtoupper`.

```php
Str::of('hello')->isLowercase();   // true
Str::of('café')->isLowercase();    // true
Str::of('Hello')->isLowercase();   // false

Str::of('HELLO')->isUppercase();   // true
Str::of('RÉSUMÉ')->isUppercase();  // true
Str::of('Hello')->isUppercase();   // false
```

## Wrapping

### Wrap

Wraps the string to a specified width.

```php
$str = Str::of('The quick brown fox jumps over the lazy dog');
$wrapped = $str->wrap(10);
// "The quick\nbrown fox\njumps over\nthe lazy\ndog"
```

**Note:** This performs smart word-wrapping to avoid breaking words.

## Comparison

### Eq

Compares two strings for value equality.

```php
$str = Str::of('Hello');
$str->eq('Hello'); // true
$str->eq(Str::of('Hello')); // true
$str->eq('World'); // false
```

## Error Handling

Methods that might return no value (`get()`, `find()`) return `Option`. Parsing methods return `Result`. Methods that transform text return a new `Str`.

```php
// Cross-module pipeline: read file, find a key, parse its value
$port = File::withOpen('/etc/config', fn(File $f): Result => $f->readAll())
    ->map(fn(Str $content) => $content->lines())
    ->map(fn(Sequence $lines) => $lines->find(fn(Str $l) => $l->startsWith('port=')))
    ->flatMap(fn(Option $line) => $line->toResult(new \RuntimeException('Key not found')))
    ->map(fn(Str $line) => $line->skip(5))
    ->flatMap(fn(Str $val) => $val->parseInt());
```
