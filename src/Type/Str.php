<?php

declare(strict_types = 1);

namespace Opal\Type;

use Opal\Collection\Pair;
use Opal\Collection\Sequence;
use Opal\Option\Option;
use Opal\Result\Result;
use Opal\Type\Str\Exception\InvalidNormalizationForm;
use Opal\Type\Str\Exception\InvalidSourceCharacters;
use Opal\Type\Str\Exception\InvalidUTF8Sequences;
use Opal\Type\Str\Exception\NormalizationError;
use Opal\Type\Str\Exception\ParseError;
use Opal\Type\Str\Exception\RegexError;

/**
 * A UTF-8 oriented string type with immutable operations.
 * Provides methods for handling UTF-8 encoded strings safely.
 *
 * NOTE: Str::of() performs zero validation and zero encoding conversion.
 * If you need to ensure valid UTF-8, use Str::isValidUtf8() to check
 * or Str::forceUtf8() to convert from another encoding.
 *
 * @psalm-immutable
 */
final readonly class Str implements \Stringable
{
    /**
     * The UTF-8 encoding constant
     */
    private const string UTF8 = 'UTF-8';

    /**
     * Unicode whitespace character class including all Unicode separators,
     * standard whitespace, zero-width characters, and BOM.
     */
    private const string UNICODE_WHITESPACE = '[\p{Z}\s\x{200B}-\x{200D}\x{FEFF}]';

    private string $value;

    /**
     * Creates a new Str instance
     *
     * @param string $value The encoded string value
     */
    private function __construct(string $value)
    {
        $this->value = $value;
    }

    #[\Override]
    /**
     * Returns a string representation when the object is used as a string
     *
     * @return string The raw UTF-8 string
     */
    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['Str' => $this->value];
    }

    /**
     * Creates a new Str instance from a string value
     *
     * Zero-validation, zero-copy: the raw string is stored as-is without encoding
     * validation or conversion. If the input is not valid UTF-8, mb_* operations
     * may produce incorrect results.
     *
     * Use isValidUtf8() to verify encoding, or forceUtf8() to convert from another encoding.
     * Unicode normalization is not applied. See normalize() for NFC/NFD/NFKC/NFKD.
     *
     * @param string $value The string value
     * @return self A new Str instance
     * @psalm-pure
     */
    public static function of(
        string $value,
    ): self {
        return new self($value);
    }

    /**
     * Creates a new empty Str instance
     *
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self('');
    }

    /**
     * Returns a new empty Str instance
     *
     */
    public function clear(): self
    {
        return self::new();
    }

    /**
     * Returns the number of Unicode code points in the string
     *
     * This counts code points, not grapheme clusters.
     * A composed emoji like a family emoji may return 7 instead of the
     * visually expected 1. Use normalize() before counting if needed.
     *
     * @return int The number of code points
     */
    public function size(): int
    {
        return \mb_strlen($this->value, self::UTF8);
    }

    /**
     * Returns the length of the string in bytes
     *
     * @return int The number of bytes
     */
    public function byteSize(): int
    {
        return \strlen($this->value);
    }

    /**
     * Inserts a string at the specified character position
     *
     * Negative offsets count from the end of the string (e.g. -1 inserts before the last character).
     * An offset beyond the string length appends the value at the end.
     *
     * @param int|Integer $offset The character position to insert at
     * @param self|string $value The string to insert
     * @return self The new string with the inserted value
     */
    public function insertAt(
        int | Integer $offset,
        self | string $value,
    ): self {
        $offset = $offset instanceof Integer ? $offset->toInt() : $offset;
        $value = $value instanceof self ? $value->value : $value;

        $before = \mb_substr($this->value, 0, $offset, self::UTF8);
        $after = \mb_substr($this->value, $offset, null, self::UTF8);

        $newString = $before . $value . $after;

        return new self($newString);
    }

    /**
     * Append the content of another Str instance to the end of this string
     *
     * @param self|string $other The string to append
     * @return self The new Str instance with the appended string
     */
    public function append(self | string $other): self
    {
        $other = $other instanceof self ? $other->value : $other;
        $newValue = $this->value . $other;

        return new self($newValue);
    }

    /**
     * Prepend the content of another Str instance to the beginning of this string
     *
     * @param self|string $other The string to prepend
     * @return self The new Str instance with the prepended string
     */
    public function prepend(self | string $other): self
    {
        $other = $other instanceof self ? $other->value : $other;
        $newValue = $other . $this->value;

        return new self($newValue);
    }

    /**
     * Checks if the string is empty
     *
     * @return bool True if the string is empty, false otherwise
     */
    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    /**
     * Removes the character at the specified index
     *
     * If the index is out of bounds, the string is returned unchanged.
     *
     * @param int|Integer $index The character index to remove
     * @return self A new Str instance with the character removed
     */
    public function removeAt(int | Integer $index): self
    {
        $index = $index instanceof Integer ? $index->toInt() : $index;

        $before = \mb_substr($this->value, 0, $index, self::UTF8);
        $after = \mb_substr($this->value, $index + 1, null, self::UTF8);
        $newValue = $before . $after;

        return new self($newValue);
    }

    /**
     * Removes all characters matching the regex pattern
     *
     * @param string|Str $pattern The regex pattern to match
     * @return Result<self, RegexError> A Result containing the new Str or a regex error
     */
    public function removeMatches(string | self $pattern): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            /** @var Result<self, RegexError> */
            return Result::ok(new self($this->value));
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        /** @var string|null $newValue */
        $newValue = @\preg_replace($pattern, '', $this->value);

        if ($newValue === null) {
            /** @psalm-suppress ImpureFunctionCall */
            /** @var Result<self, RegexError> */
            return Result::err(new RegexError(\preg_last_error_msg()));
        }

        /** @var Result<self, RegexError> */
        return Result::ok(new self($newValue));
    }

    /**
     * Truncates the string to the specified length
     *
     * @param int|Integer $length The maximum length in characters
     * @return self A new Str instance with the string truncated
     */
    public function truncate(int | Integer $length): self
    {
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($length <= 0) {
            return self::new();
        }

        if ($length >= $this->size()) {
            return new self($this->value);
        }

        return new self(\mb_substr($this->value, 0, $length, self::UTF8));
    }

    /**
     * Replaces all occurrences of a literal substring with another substring
     *
     * @param string|self $search The literal substring to search for
     * @param string|self $replace The substring to replace with
     * @return self The new string with replacements made
     */
    public function replace(string | self $search, string | self $replace): self
    {
        $search = $search instanceof self ? $search->toString() : $search;
        $replace = $replace instanceof self ? $replace->toString() : $replace;

        if ($search === '') {
            return new self($this->value);
        }

        return new self(\str_replace($search, $replace, $this->value));
    }

    /**
     * Replaces all matches of a regex pattern with a replacement string
     *
     * The 'u' (UTF-8) modifier is automatically added if not present.
     * The pattern must be a valid PCRE regex with delimiters (e.g. '/pattern/').
     *
     * @param string|self $pattern The PCRE regex pattern
     * @param string|self $replace The replacement string
     * @return Result<self, RegexError> A Result containing the new Str or a regex error
     */
    public function replaceRegex(string | self $pattern, string | self $replace): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;
        $replace = $replace instanceof self ? $replace->toString() : $replace;

        if ($pattern === '') {
            /** @var Result<self, RegexError> */
            return Result::ok(new self($this->value));
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        /** @var string|null $result */
        $result = @\preg_replace($pattern, $replace, $this->value);

        if ($result === null) {
            /** @psalm-suppress ImpureFunctionCall */
            /** @var Result<self, RegexError> */
            return Result::err(new RegexError(\preg_last_error_msg()));
        }

        /** @var Result<self, RegexError> */
        return Result::ok(new self($result));
    }

    /**
     * Converts the string to a Sequence of bytes (integers representing byte values)
     *
     * @return Sequence<int> A Sequence containing the byte values of the string
     */
    public function bytes(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<int> */
            return Sequence::new();
        }

        $unpacked = \unpack('C*', $this->value);

        if ($unpacked === false) {
            /** @var Sequence<int> */
            return Sequence::new();
        }

        /** @var Sequence<int> */
        return Sequence::ofArray(\array_values($unpacked));
    }

    /**
     * Converts the string to a Sequence of individual Unicode code points
     *
     * This method splits by code points, not grapheme clusters.
     * A composed emoji (e.g. family emoji) will be split into multiple Char instances.
     * Depending on the normalization form, the same visual string may yield different code point counts.
     *
     * @return Sequence<Char> A Sequence containing the individual characters of the string
     */
    public function chars(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<Char> */
            return Sequence::new();
        }

        // Use mb_str_split with a length of 1 to split into individual characters
        // mb_str_split always returns an array in PHP 7.4+ for valid UTF-8
        $chars = \mb_str_split($this->value, 1, self::UTF8);

        /** @var Sequence<Char> */
        return Sequence::ofArray($chars)->map(static fn(string $char) => Char::of($char));
    }

    /**
     * Splits the string into an array of substrings using the given delimiter
     *
     * @param string|Str $delimiter The delimiter to use for splitting the string
     * @return Sequence<Str> A Sequence containing the substrings resulting from the split
     */
    public function split(string | self $delimiter): Sequence
    {
        $delimiter = $delimiter instanceof self ? $delimiter->toString() : $delimiter;

        if ($this->isEmpty()) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        if ($delimiter === '') {
            $parts = \mb_str_split($this->value, 1, self::UTF8);
        } else {
            // explode() is binary-safe and handles multibyte delimiters correctly
            $parts = \explode($delimiter, $this->value);
        }

        /** @var Sequence<Str> */
        return Sequence::ofArray($parts)->map(
            static fn(string $part) => Str::of($part),
        );
    }

    /**
     * Splits the string into two substrings at the given index.
     *
     * Negative indices count from the end of the string. Indices beyond the
     * length of the string clamp to the end (the second part is empty).
     * Splitting an empty string yields a pair of empty strings.
     *
     * @param int|Integer $index The index at which to split the string
     * @return Pair<Str, Str> The substring before and after the index
     */
    public function splitAt(int | Integer $index): Pair
    {
        $index = $index instanceof Integer ? $index->toInt() : $index;

        $before = \mb_substr($this->value, 0, $index, self::UTF8);
        $after = \mb_substr($this->value, $index, null, self::UTF8);

        return Pair::of(new self($before), new self($after));
    }

    /**
     * Splits the string into an array of substrings at whitespace characters
     *
     * @return Sequence<Str> A Sequence containing the substrings resulting from the split
     */
    public function splitWhitespace(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        $pattern = '/' . self::UNICODE_WHITESPACE . '+/u';
        $parts = \preg_split($pattern, $this->value, -1, \PREG_SPLIT_NO_EMPTY);
        \assert(\is_array($parts));

        /** @var Sequence<Str> */
        return Sequence::ofArray($parts)->map(
            static fn(string $part) => Str::of($part),
        );
    }

    /**
     * Pads the string to the specified length with the given pad string at the start
     *
     * @param int<0, max>|Integer $targetLength The target length after padding
     * @param string|Str $padString The string to use for padding (default: space)
     * @return self A new Str instance with padding applied
     */
    public function padStart(int | Integer $targetLength, string | self $padString): self
    {
        $targetLength = $targetLength instanceof Integer ? $targetLength->toInt() : $targetLength;
        $targetLength = \max(0, $targetLength);
        $padString = $padString instanceof self ? $padString->toString() : $padString;

        $currentLength = $this->size();

        if ($targetLength <= $currentLength || $padString === '') {
            return new self($this->value);
        }

        $paddingLength = $targetLength - $currentLength;

        // For multibyte characters, calculate how many repetitions is needed
        $padCharLen = \mb_strlen($padString, self::UTF8);
        $repetitions = (int) \ceil($paddingLength / $padCharLen);
        $paddingText = \mb_substr(\str_repeat($padString, $repetitions), 0, $paddingLength, self::UTF8);

        $padded = $paddingText . $this->value;

        return new self($padded);
    }

    /**
     * Pads the string to the specified length with the given pad string at the end
     *
     * @param int<0, max>|Integer $targetLength The target length after padding
     * @param string|Str $padString The string to use for padding (default: space)
     * @return self A new Str instance with padding applied
     */
    public function padEnd(int | Integer $targetLength, string | self $padString): self
    {
        $targetLength = $targetLength instanceof Integer ? $targetLength->toInt() : $targetLength;
        $targetLength = \max(0, $targetLength);
        $padString = $padString instanceof self ? $padString->toString() : $padString;

        $currentLength = $this->size();

        if ($targetLength <= $currentLength || $padString === '') {
            return new self($this->value);
        }

        $paddingLength = $targetLength - $currentLength;

        // For multibyte characters, calculate how many repetitions is needed
        $padCharLen = \mb_strlen($padString, self::UTF8);
        $repetitions = (int) \ceil($paddingLength / $padCharLen);
        $paddingText = \mb_substr(\str_repeat($padString, $repetitions), 0, $paddingLength, self::UTF8);

        $padded = $this->value . $paddingText;

        return new self($padded);
    }

    /**
     * Converts the string to lowercase
     *
     * @return self A new Str instance with the string converted to lowercase
     */
    public function toLowercase(): self
    {
        return new self(\mb_strtolower($this->value, self::UTF8));
    }

    /**
     * Converts the string to uppercase
     *
     * @return self A new Str instance with the string converted to uppercase
     */
    public function toUppercase(): self
    {
        return new self(\mb_strtoupper($this->value, self::UTF8));
    }

    /**
     * Trims whitespace from the beginning and end of the string
     *
     * @return self A new Str instance with the string trimmed
     */
    public function trim(): self
    {
        $pattern = '/^' . self::UNICODE_WHITESPACE . '+|' . self::UNICODE_WHITESPACE . '+$/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    /**
     * Trims whitespace from the beginning of the string
     *
     * @return self A new Str instance with the string trimmed
     */
    public function trimStart(): self
    {
        $pattern = '/^' . self::UNICODE_WHITESPACE . '+/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    /**
     * Trims whitespace from the end of the string
     *
     * @return self A new Str instance with the string trimmed
     */
    public function trimEnd(): self
    {
        $pattern = '/' . self::UNICODE_WHITESPACE . '+$/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    /**
     * Returns a new string repeated n times
     *
     * @param int<0, max>|Integer $count The number of times to repeat the string
     * @return self A new Str instance with the repeated string
     */
    public function repeat(int | Integer $count): self
    {
        $count = $count instanceof Integer ? $count->toInt() : $count;
        $count = \max(0, $count);

        if ($count === 0 || $this->isEmpty()) {
            return self::new();
        }

        return new self(\str_repeat($this->value, $count));
    }

    /**
     * Strips the given prefix from the string if it exists
     *
     * @param string|Str $prefix The prefix to remove
     * @return self A new Str instance with the prefix removed (unchanged if prefix doesn't match)
     */
    public function stripPrefix(string | self $prefix): self
    {
        $prefix = $prefix instanceof self ? $prefix->toString() : $prefix;

        if ($this->isEmpty() || $prefix === '') {
            return new self($this->value);
        }

        if ($this->startsWith($prefix)) {
            $prefixLen = \mb_strlen($prefix, self::UTF8);

            return new self(\mb_substr($this->value, $prefixLen, null, self::UTF8));
        }

        return new self($this->value);
    }

    /**
     * Strips the given suffix from the string if it exists
     *
     * @param string|Str $suffix The suffix to remove
     * @return self A new Str instance with the suffix removed (unchanged if suffix doesn't match)
     */
    public function stripSuffix(string | self $suffix): self
    {
        $suffix = $suffix instanceof self ? $suffix->toString() : $suffix;

        if ($this->isEmpty() || $suffix === '') {
            return new self($this->value);
        }

        if ($this->endsWith($suffix)) {
            $valueLen = \mb_strlen($this->value, self::UTF8);
            $suffixLen = \mb_strlen($suffix, self::UTF8);

            return new self(\mb_substr($this->value, 0, $valueLen - $suffixLen, self::UTF8));
        }

        return new self($this->value);
    }

    /**
     * Checks if the string starts with the given prefix
     *
     * @param string|Str $prefix The prefix to check for
     * @return bool True if the string starts with the prefix
     */
    public function startsWith(string | self $prefix): bool
    {
        $prefix = $prefix instanceof self ? $prefix->toString() : $prefix;

        if ($prefix === '') {
            return true;
        }

        if ($this->isEmpty()) {
            return false;
        }

        return \mb_strpos($this->value, $prefix, 0, self::UTF8) === 0;
    }

    /**
     * Checks if the string ends with the given suffix
     *
     * @param string|Str $suffix The suffix to check for
     * @return bool True if the string ends with the suffix
     */
    public function endsWith(string | self $suffix): bool
    {
        $suffix = $suffix instanceof self ? $suffix->toString() : $suffix;

        if ($suffix === '') {
            return true;
        }

        if ($this->isEmpty()) {
            return false;
        }

        $valueLength = \mb_strlen($this->value, self::UTF8);
        $suffixLength = \mb_strlen($suffix, self::UTF8);

        if ($suffixLength > $valueLength) {
            return false;
        }

        $start = $valueLength - $suffixLength;

        return \mb_substr($this->value, $start, null, self::UTF8) === $suffix;
    }

    /**
     * Replace a range of characters with a new string
     *
     * @param int|Integer $start The starting index
     * @param int|Integer $length The length of the range to replace
     * @param string|self $replacement The string to insert
     * @return self The new string with the range replaced
     */
    public function replaceRange(
        int | Integer $start,
        int | Integer $length,
        string | self $replacement,
    ): self {
        $start = $start instanceof Integer ? $start->toInt() : $start;
        $length = $length instanceof Integer ? $length->toInt() : $length;
        $replacement = $replacement instanceof self ? $replacement->toString() : $replacement;

        $beforePart = \mb_substr(
            $this->value,
            0,
            $start,
            self::UTF8,
        );

        $afterPart = \mb_substr(
            $this->value,
            $start + $length,
            null,
            self::UTF8,
        );

        $newString = $beforePart . $replacement . $afterPart;

        return new self($newString);
    }

    /**
     * Wraps the string to a specified line length
     *
     * The width must be greater than 0. If a negative or zero Integer is provided, it will be treated as 1.
     *
     * @param int<1, max>|Integer $width The maximum line length
     * @param string $break The line break character(s) to use
     * @return self A new Str instance with line breaks inserted
     */
    public function wrap(int | Integer $width, string $break = "\n"): self
    {
        $width = $width instanceof Integer ? $width->toInt() : $width;
        $width = \max(1, $width);

        if ($this->isEmpty()) {
            return new self($this->value);
        }

        if ($width >= $this->size()) {
            return new self($this->value);
        }

        // For very small widths, character-by-character approach
        if ($width <= 3) {
            return $this->wrapSmallWidth($width, $break);
        }

        // Split into words for normal wrapping
        $result = '';
        $words = \preg_split('/\s+/u', $this->value, -1, \PREG_SPLIT_NO_EMPTY);

        if ($words === false) {
            return new self($this->value);
        }

        $lineLength = 0;
        $isFirstWord = true;

        foreach ($words as $word) {
            $wordLength = \mb_strlen($word, self::UTF8);

            // Special case: If this word is too long to fit on a line
            if ($wordLength > $width) {
                // If we were in the middle of a line, end it first
                if (!$isFirstWord && $lineLength > 0) {
                    $result .= $break;
                }

                // Break down the long word into chunks
                $result .= $this->wrapLongWord($word, $width, $break);
                $lineLength = \mb_strlen(\mb_substr($word, $wordLength - ($wordLength % $width), null, self::UTF8), self::UTF8);

                if ($lineLength === 0 && $wordLength > 0) {
                    $lineLength = $width; // We ended on a perfect boundary
                }
                $isFirstWord = false;

                continue;
            }

            // Normal case: This word can fit on a line
            // Check if it would make the current line too long
            if (!$isFirstWord && $lineLength + 1 + $wordLength > $width) {
                $result .= $break;
                $result .= $word;
                $lineLength = $wordLength;
            } else {
                // Add space before non-first words
                if (!$isFirstWord) {
                    $result .= ' ';
                    $lineLength++;
                }
                $result .= $word;
                $lineLength += $wordLength;
            }

            $isFirstWord = false;
        }

        return new self($result);
    }

    /**
     * Attempt to convert the string to an integer
     *
     * @return Result<Integer, ParseError> The integer value or an error
     */
    public function parseInteger(): Result
    {
        if ($this->isEmpty()) {
            /** @var Result<Integer, ParseError> */
            return Result::err(
                new ParseError('Cannot convert empty string to integer - string must contain numeric digits'),
            );
        }

        if (!\preg_match('/^[+-]?\d+$/', $this->value)) {
            /** @var Result<Integer, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid integer - must be a whole number with optional sign', $this->value),
                ),
            );
        }

        $value = (int) $this->value;

        // Check for overflow: compare the cast result back to a normalized string
        // ltrim '+' handles "+42" which is valid but (string)(int)"+42" gives "42"
        $normalized = \ltrim($this->value, '+');

        if ((string) $value !== $normalized && \is_numeric($this->value)) {
            /** @var Result<Integer, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf(
                        'Number "%s" is too large for PHP\'s integer type. Max value: %s, Min value: %s',
                        $this->value,
                        \PHP_INT_MAX,
                        \PHP_INT_MIN,
                    ),
                ),
            );
        }

        /** @var Result<Integer, ParseError> */
        return Result::ok(Integer::of($value));
    }

    /**
     * Attempt to convert the string to a Double
     *
     * @return Result<Double, ParseError> The float value or an error
     */
    public function parseDouble(): Result
    {
        if ($this->isEmpty()) {
            /** @var Result<Double, ParseError> */
            return Result::err(
                new ParseError('Cannot convert empty string to float - string must contain a numeric value'),
            );
        }

        if (!\is_numeric($this->value)) {
            /** @var Result<Double, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid float - expected format is [-+]?[0-9]*\.?[0-9]+', $this->value),
                ),
            );
        }

        $floatValue = (float) $this->value;

        if (\is_infinite($floatValue)) {
            /** @var Result<Double, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" is too large for a float (resulted in INF)', $this->value),
                ),
            );
        }

        if (\is_nan($floatValue)) {
            /** @var Result<Double, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" resulted in NaN which is not a valid float', $this->value),
                ),
            );
        }

        /** @var Result<Double, ParseError> */
        return Result::ok(Double::of($floatValue));
    }

    /**
     * Attempt to convert the string to a native int
     *
     * @return Result<int, ParseError> The int value or an error
     */
    public function parseInt(): Result
    {
        if ($this->isEmpty()) {
            /** @var Result<int, ParseError> */
            return Result::err(
                new ParseError('Cannot convert empty string to integer - string must contain numeric digits'),
            );
        }

        if (!\preg_match('/^[+-]?\d+$/', $this->value)) {
            /** @var Result<int, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid integer - must be a whole number with optional sign', $this->value),
                ),
            );
        }

        $value = (int) $this->value;
        $normalized = \ltrim($this->value, '+');

        if ((string) $value !== $normalized && \is_numeric($this->value)) {
            /** @var Result<int, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf(
                        'Number "%s" is too large for PHP\'s integer type. Max value: %s, Min value: %s',
                        $this->value,
                        \PHP_INT_MAX,
                        \PHP_INT_MIN,
                    ),
                ),
            );
        }

        /** @var Result<int, ParseError> */
        return Result::ok($value);
    }

    /**
     * Attempt to convert the string to a native float
     *
     * @return Result<float, ParseError> The float value or an error
     */
    public function parseFloat(): Result
    {
        if ($this->isEmpty()) {
            /** @var Result<float, ParseError> */
            return Result::err(
                new ParseError('Cannot convert empty string to float - string must contain a numeric value'),
            );
        }

        if (!\is_numeric($this->value)) {
            /** @var Result<float, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid float - expected format is [-+]?[0-9]*\.?[0-9]+', $this->value),
                ),
            );
        }

        $floatValue = (float) $this->value;

        if (\is_infinite($floatValue)) {
            /** @var Result<float, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" is too large for a float (resulted in INF)', $this->value),
                ),
            );
        }

        if (\is_nan($floatValue)) {
            /** @var Result<float, ParseError> */
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" resulted in NaN which is not a valid float', $this->value),
                ),
            );
        }

        /** @var Result<float, ParseError> */
        return Result::ok($floatValue);
    }

    /**
     * Attempt to convert the string to a boolean
     *
     * "true", "1" are considered true
     * "false", "0" are considered false
     *
     * @return Result<bool, ParseError> The boolean value or an error
     */
    public function parseBool(): Result
    {
        if ($this->isEmpty()) {
            /** @var Result<bool, ParseError> */
            return Result::err(
                new ParseError('Cannot convert empty string to boolean - expected values: true/false, 1/0'),
            );
        }

        $lower = \mb_strtolower($this->value, self::UTF8);

        if (\in_array($lower, ['true', '1'], true)) {
            /** @var Result<bool, ParseError> */
            return Result::ok(true);
        }

        if (\in_array($lower, ['false', '0'], true)) {
            /** @var Result<bool, ParseError> */
            return Result::ok(false);
        }

        /** @var Result<bool, ParseError> */
        return Result::err(
            new ParseError(
                \sprintf('String "%s" does not represent a valid boolean - expected values: true/false, 1/0', $this->value),
            ),
        );
    }

    /**
     * Checks if the string contains the given substring
     *
     * @param string|Str $substring The substring to check for
     * @return bool True if the string contains the substring
     */
    public function contains(string | self $substring): bool
    {
        $substring = $substring instanceof self ? $substring->toString() : $substring;

        if ($substring === '') {
            return true;
        }

        if ($this->isEmpty()) {
            return false;
        }

        return \mb_strpos($this->value, $substring, 0, self::UTF8) !== false;
    }

    /**
     * Returns a Sequence of all matches of a pattern in the string
     *
     * @param string|Str $pattern The regex pattern to match with "u" modifier for UTF-8
     * @return Sequence<Str> A Sequence with all matching substrings
     */
    public function matches(string | self $pattern): Sequence
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            return Sequence::new();
        }

        if ($this->isEmpty()) {
            return Sequence::new();
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        $matches = [];
        \preg_match_all($pattern, $this->value, $matches);

        if (!isset($matches[0]) || \count($matches[0]) === 0) {
            return Sequence::new();
        }

        return Sequence::ofArray($matches[0])->map(
            static fn(string $match) => Str::of($match),
        );
    }

    /**
     * Returns a Sequence over the indices of all matches of a pattern in the string
     *
     * @param string|Str $pattern The regex pattern to match with "u" modifier for UTF-8
     * @return Sequence<Pair<int<0, max>, Str>> A Sequence of Pair(position, match)
     */
    public function matchIndices(string | self $pattern): Sequence
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            return Sequence::new();
        }

        if ($this->isEmpty()) {
            return Sequence::new();
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        $matches = [];
        $offsets = [];

        // Use preg_match_all with PREG_OFFSET_CAPTURE to get byte offsets
        if (
            \preg_match_all(
                $pattern,
                $this->value,
                $matches,
                \PREG_OFFSET_CAPTURE,
            ) === false
        ) {
            return Sequence::new();
        }

        if (!isset($matches[0]) || \count($matches[0]) === 0) {
            return Sequence::new();
        }

        // Convert byte offsets to UTF-8 character offsets
        foreach ($matches[0] as $match) {
            $byteOffset = $match[1];
            $matchText = $match[0];

            // Compute character offset: extract bytes then count UTF-8 characters
            $substring = \substr($this->value, 0, $byteOffset);
            $charOffset = \mb_strlen($substring, self::UTF8);

            $offsets[] = Pair::of($charOffset, self::of($matchText));
        }

        return Sequence::ofArray($offsets);
    }

    /**
     * Applies a function to the string and returns a new string
     *
     * @param callable(string): string $mapper A function that takes a string and returns a string
     * @return self A new string with the function applied
     */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return self::of($mapper($this->value));
    }

    /**
     * Returns the string with Unicode normalization applied
     *
     * @param non-empty-string $form Normalization form (NFC, NFD, NFKC, NFKD)
     * @return Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> A result containing the normalized string or an error
     */
    public function normalize(string $form = 'NFC'): Result
    {
        if (!\extension_loaded('intl')) {
            /** @var Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> */
            return Result::err(new \RuntimeException('The intl extension is required for Unicode normalization'));
        }

        $validForms = ['NFC', 'NFD', 'NFKC', 'NFKD'];

        if (!\in_array($form, $validForms, true)) {
            /** @var Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> */
            return Result::err(new InvalidNormalizationForm(
                "Invalid normalization form: $form. Valid options are: " .
                \implode(', ', $validForms),
            ));
        }

        $formConstants = [
            'NFC' => \Normalizer::FORM_C,
            'NFD' => \Normalizer::FORM_D,
            'NFKC' => \Normalizer::FORM_KC,
            'NFKD' => \Normalizer::FORM_KD,
        ];

        /** @psalm-suppress ImpureFunctionCall */
        if (\normalizer_is_normalized($this->value, $formConstants[$form])) {
            /** @var Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> */
            return Result::ok(new self($this->value));
        }

        $normalized = \normalizer_normalize(
            $this->value,
            $formConstants[$form],
        );

        if ($normalized === false) {
            /** @var Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> */
            return Result::err(new NormalizationError('Unicode normalization failed'));
        }

        /** @var Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException> */
        return Result::ok(new self($normalized));
    }

    /**
     * Checks if the string is valid UTF-8
     *
     * @return bool True if the string is valid UTF-8
     */
    public function isValidUtf8(): bool
    {
        return self::isUtf8($this->value);
    }

    /**
     * Escapes every character to \u{XXXX} notation
     *
     * Every character, including ASCII, is escaped to its Unicode code point representation.
     * Invalid UTF-8 characters are replaced with \u{FFFD}.
     *
     * @return self A new Str instance with all characters escaped
     */
    public function escapeUnicode(): self
    {
        if ($this->isEmpty()) {
            return self::new();
        }

        $escaped = '';
        $length = \mb_strlen($this->value, self::UTF8);

        for ($i = 0; $i < $length; $i++) {
            $char = \mb_substr($this->value, $i, 1, self::UTF8);
            $code = \mb_ord($char, self::UTF8);

            if ($code === false) {
                $escaped .= '\\u{FFFD}';

                continue;
            }

            $escaped .= '\\u{' . \dechex($code) . '}';
        }

        return new self($escaped);
    }

    /**
     * Escapes non-ASCII-printable characters to \u{XXXX} notation
     *
     * ASCII printable characters (32-126) are kept as-is.
     * All other characters (control chars, non-ASCII) are escaped as \u{XXXX}.
     * Invalid UTF-8 characters are replaced with \u{FFFD}.
     *
     * @return self A new Str instance with non-printable characters escaped
     */
    public function escapeDebug(): self
    {
        if ($this->isEmpty()) {
            return self::new();
        }

        $escaped = '';
        $length = \mb_strlen($this->value, self::UTF8);

        for ($i = 0; $i < $length; $i++) {
            $char = \mb_substr($this->value, $i, 1, self::UTF8);
            $code = \mb_ord($char, self::UTF8);

            if ($code === false) {
                $escaped .= '\\u{FFFD}';

                continue;
            }

            if ($code >= 32 && $code <= 126) {
                $escaped .= $char;
            } else {
                $escaped .= '\\u{' . \dechex($code) . '}';
            }
        }

        return new self($escaped);
    }

    /**
     * Returns a substring of the string
     *
     * @param int|Integer $start The starting index of the substring
     * @param int|Integer $length The length of the substring
     * @return Option<self> A new Str with the substring, or None if the indices are invalid
     */
    public function getRange(int | Integer $start, int | Integer $length): Option
    {
        $startInt = $start instanceof Integer ? $start->toInt() : $start;
        $lengthInt = $length instanceof Integer ? $length->toInt() : $length;
        $size = $this->size();

        if ($startInt < 0 || $startInt >= $size) {
            return Option::none();
        }

        if ($startInt + $lengthInt > $size) {
            $lengthInt = $size - $startInt;
        }

        return Option::some(
            new self(\mb_substr($this->value, $startInt, $lengthInt, self::UTF8)),
        );
    }

    /**
     * Returns the character at the given index
     *
     * @param int|Integer $index The index of the character to get
     * @return Option<Char> The character at the given index, or None if out of bounds
     */
    public function get(int | Integer $index): Option
    {
        $index = $index instanceof Integer ? $index->toInt() : $index;

        if ($index < 0 || $index >= $this->size()) {
            return Option::none();
        }

        return Option::some(
            Char::of(\mb_substr($this->value, $index, 1, self::UTF8)),
        );
    }

    /**
     * Finds the first occurrence of a substring in the string
     *
     * @param string|Str $needle The substring to search for
     * @return Option<int> The index of the first occurrence, or None if not found
     */
    public function find(string | self $needle): Option
    {
        $needle = $needle instanceof self ? $needle->toString() : $needle;

        if ($needle === '') {
            return Option::some(0);
        }

        $pos = \mb_strpos($this->value, $needle, 0, self::UTF8);

        return $pos === false ? Option::none() : Option::some($pos);
    }

    /**
     * Checks if the string is ASCII
     *
     * @return bool True if the string is ASCII, false otherwise
     */
    public function isAscii(): bool
    {
        if ($this->isEmpty()) {
            return true;
        }

        // Native byte scan; Char::isAscii uses mb_ord since it has a single codepoint.
        return !\preg_match('/[\x80-\xFF]/', $this->value);
    }

    /**
     * Checks if the string represents a numeric value
     *
     * Delegates to PHP's is_numeric(): accepts integers, floats, and scientific notation
     * (e.g. "42", "3.14", "1e5", "+0.5", "-3").
     *
     * @return bool True if the string is numeric, false otherwise (including empty strings)
     */
    public function isNumeric(): bool
    {
        return \is_numeric($this->value);
    }

    // --- ASCII inspection (ctype_*) ---

    /**
     * Checks if the string contains only ASCII alphabetic characters (a-z, A-Z)
     *
     * For Unicode-aware alphabetic check, use isAlphabetic().
     *
     * @return bool True if non-empty and all characters are ASCII letters, false otherwise
     */
    public function isAsciiAlphabetic(): bool
    {
        return $this->value !== '' && \ctype_alpha($this->value);
    }

    /**
     * Checks if the string contains only ASCII alphanumeric characters (a-z, A-Z, 0-9)
     *
     * For Unicode-aware alphanumeric check, use isAlphanumeric().
     *
     * @return bool True if non-empty and all characters are ASCII letters or digits, false otherwise
     */
    public function isAsciiAlphanumeric(): bool
    {
        return $this->value !== '' && \ctype_alnum($this->value);
    }

    /**
     * Checks if the string contains only ASCII digit characters (0-9)
     *
     * Unlike isNumeric(), this rejects signs, decimal points, and scientific notation.
     * For Unicode-aware digit check, use isDigit().
     *
     * @return bool True if non-empty and all characters are ASCII digits, false otherwise
     */
    public function isAsciiDigit(): bool
    {
        return $this->value !== '' && \ctype_digit($this->value);
    }

    /**
     * Checks if the string contains only ASCII whitespace characters
     *
     * Whitespace characters: space, tab, newline, carriage return, vertical tab, form feed.
     * For Unicode-aware whitespace check, use isWhitespace().
     *
     * @return bool True if non-empty and all characters are whitespace, false otherwise
     */
    public function isAsciiWhitespace(): bool
    {
        return $this->value !== '' && \ctype_space($this->value);
    }

    // --- Unicode inspection (IntlChar, consistent with Char) ---

    /**
     * Checks if all characters are alphabetic (Unicode-aware)
     *
     * Consistent with Char::isAlphabetic(). Uses IntlChar::isalpha per codepoint.
     *
     * @return bool True if non-empty and all characters are alphabetic, false otherwise
     */
    public function isAlphabetic(): bool
    {
        return $this->allCharsMatch(\IntlChar::isalpha(...));
    }

    /**
     * Checks if all characters are alphanumeric (Unicode-aware)
     *
     * Consistent with Char::isAlphanumeric(). Uses IntlChar::isalnum per codepoint.
     *
     * @return bool True if non-empty and all characters are alphanumeric, false otherwise
     */
    public function isAlphanumeric(): bool
    {
        return $this->allCharsMatch(\IntlChar::isalnum(...));
    }

    /**
     * Checks if all characters are digits (Unicode-aware)
     *
     * Consistent with Char::isDigit(). Uses IntlChar::isdigit per codepoint.
     *
     * @return bool True if non-empty and all characters are digits, false otherwise
     */
    public function isDigit(): bool
    {
        return $this->allCharsMatch(\IntlChar::isdigit(...));
    }

    /**
     * Checks if all characters are whitespace (Unicode-aware)
     *
     * Consistent with Char::isWhitespace(). Uses IntlChar::isWhitespace per codepoint.
     *
     * @return bool True if non-empty and all characters are whitespace, false otherwise
     */
    public function isWhitespace(): bool
    {
        return $this->allCharsMatch(\IntlChar::isWhitespace(...));
    }

    /**
     * Checks if all characters are punctuation (Unicode-aware)
     *
     * Consistent with Char::isPunctuation(). Uses IntlChar::ispunct per codepoint.
     *
     * @return bool True if non-empty and all characters are punctuation, false otherwise
     */
    public function isPunctuation(): bool
    {
        return $this->allCharsMatch(\IntlChar::ispunct(...));
    }

    /**
     * Checks if all characters are control characters (Unicode-aware)
     *
     * Consistent with Char::isControl(). Uses IntlChar::iscntrl per codepoint.
     *
     * @return bool True if non-empty and all characters are control characters, false otherwise
     */
    public function isControl(): bool
    {
        return $this->allCharsMatch(\IntlChar::iscntrl(...));
    }

    /**
     * Checks if all characters are printable (Unicode-aware)
     *
     * Consistent with Char::isPrintable(). Uses IntlChar::isprint per codepoint.
     *
     * @return bool True if non-empty and all characters are printable, false otherwise
     */
    public function isPrintable(): bool
    {
        return $this->allCharsMatch(\IntlChar::isprint(...));
    }

    /**
     * Checks if all characters are hexadecimal digits (Unicode-aware)
     *
     * Consistent with Char::isHexadecimal(). Uses IntlChar::isxdigit per codepoint.
     *
     * @return bool True if non-empty and all characters are hex digits, false otherwise
     */
    public function isHexadecimal(): bool
    {
        return $this->allCharsMatch(\IntlChar::isxdigit(...));
    }

    // --- Case inspection (Unicode-aware via mb_*) ---

    /**
     * Checks if the string is entirely lowercase (Unicode-aware)
     *
     * Uses mb_strtolower for full Unicode support.
     *
     * @return bool True if non-empty and the string equals its lowercase form, false otherwise
     */
    public function isLowercase(): bool
    {
        return $this->value !== '' && \mb_strtolower($this->value, self::UTF8) === $this->value;
    }

    /**
     * Checks if the string is entirely uppercase (Unicode-aware)
     *
     * Uses mb_strtoupper for full Unicode support.
     *
     * @return bool True if non-empty and the string equals its uppercase form, false otherwise
     */
    public function isUppercase(): bool
    {
        return $this->value !== '' && \mb_strtoupper($this->value, self::UTF8) === $this->value;
    }

    /**
     * Splits the string into lines
     *
     * @return Sequence<Str> A Sequence of Str lines
     */
    public function lines(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        $lines = \preg_split('/\r\n|\n|\r/u', $this->value);

        if (!\is_array($lines)) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        /** @var Sequence<Str> */
        return Sequence::ofArray($lines)->map(
            static fn(string $line) => Str::of($line),
        );
    }

    /**
     * Returns a new string containing the first $length characters of the current string.
     *
     * @param int|Integer $length The number of characters to take.
     * @return Str The new string.
     */
    public function take(int | Integer $length): self
    {
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($length <= 0 || $this->isEmpty()) {
            return self::new();
        }

        $value = \mb_substr($this->value, 0, $length, self::UTF8);

        return new self($value);
    }

    /**
     * Returns a new string containing the last $length characters of the current string.
     *
     * @param int|Integer $length The number of characters to drop from the start of the string.
     * @return Str The new string.
     */
    public function skip(int | Integer $length): self
    {
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($this->isEmpty()) {
            return self::new();
        }

        if ($length <= 0) {
            return new self($this->value);
        }

        $value = \mb_substr($this->value, $length, null, self::UTF8);

        return new self($value);
    }

    /**
     * Compares this string with another for equality by value
     *
     * @param self|string $other The string to compare with
     * @return bool True if the strings are equal
     */
    public function eq(self | string $other): bool
    {
        $other = $other instanceof self ? $other->value : $other;

        return $this->value === $other;
    }

    /**
     * Returns the raw UTF-8 string value
     *
     * @return string The raw UTF-8 string
     */
    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Try to encode a string to UTF-8
     *
     * When $sourceEncoding is null, detection is attempted using the following encodings:
     * UTF-8, ASCII, ISO-8859-1, Windows-1252, ISO-8859-15, Windows-1251, ISO-8859-2,
     * ISO-8859-5, ISO-8859-9, Shift_JIS, GB2312.
     *
     * For best results, provide the source encoding explicitly when known.
     *
     * @param non-empty-string|null $sourceEncoding Optional explicit source encoding
     * @return Result<Str, InvalidSourceCharacters|InvalidUTF8Sequences> A Result containing the UTF-8 encoded string or an error
     * @psalm-suppress ImpureMethodCall
     */
    public function forceUtf8(?string $sourceEncoding = null): Result
    {
        $result = $this->encode($this->value, $sourceEncoding);

        if ($result->isErr()) {
            /** @var Result<Str, InvalidSourceCharacters|InvalidUTF8Sequences> */
            return $result;
        }

        /** @var Result<Str, InvalidSourceCharacters|InvalidUTF8Sequences> */
        return $result->map(static fn(string $encoded) => Str::of($encoded));
    }

    /**
     * Ensures a PCRE pattern has the 'u' (UTF-8) modifier
     *
     * Parses the pattern to extract delimiter, content, and modifiers,
     * then adds 'u' to the modifiers if not already present.
     *
     * @return string The pattern with 'u' modifier guaranteed
     *
     * @psalm-pure
     */
    /**
     * Checks whether all codepoints in the string satisfy the given IntlChar predicate
     *
     * @param callable(int): ?bool $predicate An IntlChar classification function
     *
     * @return bool True if non-empty and every codepoint satisfies the predicate
     *
     * @psalm-suppress ImpureFunctionCall
     */
    private function allCharsMatch(callable $predicate): bool
    {
        if ($this->value === '') {
            return false;
        }

        $length = \mb_strlen($this->value, self::UTF8);

        for ($i = 0; $i < $length; $i++) {
            $codepoint = \IntlChar::ord(\mb_substr($this->value, $i, 1, self::UTF8));

            if ($codepoint === null || $predicate($codepoint) !== true) {
                return false;
            }
        }

        return true;
    }

    /**
     * @psalm-pure
     */
    private static function isUtf8(string $value): bool
    {
        return \mb_check_encoding($value, self::UTF8);
    }

    /**
     * @psalm-pure
     */
    private static function ensureUtf8Pattern(string $pattern): string
    {
        if ($pattern === '') {
            return $pattern;
        }

        $delimiter = $pattern[0];

        // Find the closing delimiter (last occurrence)
        $lastDelimiterPos = \strrpos($pattern, $delimiter, 1);

        if ($lastDelimiterPos === false) {
            // No valid PCRE structure -- wrap in delimiters
            return '/' . $pattern . '/u';
        }

        $modifiers = \substr($pattern, $lastDelimiterPos + 1);

        if (\str_contains($modifiers, 'u')) {
            return $pattern;
        }

        return $pattern . 'u';
    }

    /**
     * Helper method for wrapping very long words
     *
     * @param string $word The word to wrap
     * @param int $width The maximum line width
     * @param string $break The line break character to use
     * @return string The wrapped word
     */
    private function wrapLongWord(string $word, int $width, string $break): string
    {
        $result = '';
        $wordLength = \mb_strlen($word, self::UTF8);

        for ($i = 0; $i < $wordLength; $i += $width) {
            if ($i > 0) {
                $result .= $break;
            }
            $result .= \mb_substr($word, $i, $width, self::UTF8);
        }

        return $result;
    }

    /**
     * Helper method for wrapping at very small widths (character by character)
     *
     * @param int $width The maximum line width
     * @param string $break The line break character to use
     * @return self The wrapped string
     */
    private function wrapSmallWidth(int $width, string $break): self
    {
        $result = '';
        $chars = $this->chars();
        $count = $chars->size();

        $chars = $chars->map(static fn(Char $char) => $char->toString())->toArray();

        for ($i = 0; $i < $count; $i++) {
            $result .= $chars[$i];

            // Add a line break after all $width characters, but not at the end
            if (($i + 1) % $width === 0 && $i < $count - 1) {
                $result .= $break;
            }
        }

        return new self($result);
    }

    /**
     * Encodes a string to UTF-8, handling multiple source encodings
     * and performing validation
     *
     * @param string $value The string to encode
     * @param non-empty-string|null $sourceEncoding Optional explicit source encoding
     * @return Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> A Result containing the encoded string or an error
     */
    private function encode(
        string $value,
        ?string $sourceEncoding = null,
    ): Result {
        if ($value === '') {
            /** @var Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> */
            return Result::ok('');
        }

        if (
            $sourceEncoding === null &&
            self::isUtf8($value)
        ) {
            // Already valid UTF-8, strip BOM if present
            if (\strncmp($value, "\xEF\xBB\xBF", 3) === 0) {
                $value = \substr($value, 3);
            }

            /** @var Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> */
            return Result::ok($value);
        }

        if ($sourceEncoding === null) {
            // Use BOM as encoding hint before stripping it
            $detectedViaBom = false;

            if (\strncmp($value, "\xEF\xBB\xBF", 3) === 0) {
                $sourceEncoding = self::UTF8;
                $value = \substr($value, 3);
                $detectedViaBom = true;
            }

            if (!$detectedViaBom) {
                $encodings = [
                    self::UTF8,
                    'ASCII',
                    'ISO-8859-1',
                    'Windows-1252',
                    'ISO-8859-15',
                    'Windows-1251',
                    'ISO-8859-2',
                    'ISO-8859-5',
                    'ISO-8859-9',
                    'Shift_JIS',
                    'GB2312',
                ];

                // In PHP 8.4+, some encodings may not be supported
                $supportedEncodings = [];

                foreach ($encodings as $encoding) {
                    if (@\mb_check_encoding('', $encoding)) {
                        $supportedEncodings[] = $encoding;
                    }
                }

                $sourceEncoding = \mb_detect_encoding($value, $supportedEncodings, true);

                if ($sourceEncoding === false) {
                    $sourceEncoding = self::UTF8;
                }
            }
        } else {
            // Explicit encoding provided, still strip UTF-8 BOM if present
            if (\strncmp($value, "\xEF\xBB\xBF", 3) === 0) {
                $value = \substr($value, 3);
            }
        }

        // At this point, $sourceEncoding is always set (either explicit or detected)
        \assert(\is_string($sourceEncoding));

        // Convert to UTF-8
        $convertedString = \mb_convert_encoding(
            $value,
            self::UTF8,
            $sourceEncoding,
        );

        if ($convertedString === false) {
            /** @var Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> */
            return Result::err(
                new InvalidSourceCharacters(
                    \sprintf(
                        'Failed to encode string from %s to UTF-8: possible invalid source character(s) in string',
                        $sourceEncoding,
                    ),
                ),
            );
        }

        // Validate UTF-8 -- if conversion produced invalid sequences, report error
        if (!self::isUtf8($convertedString)) {
            /** @var Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> */
            return Result::err(
                new InvalidUTF8Sequences(
                    \sprintf(
                        'String contains invalid UTF-8 sequences that could not be converted. Source encoding: %s',
                        $sourceEncoding,
                    ),
                ),
            );
        }

        /** @var Result<string, InvalidSourceCharacters|InvalidUTF8Sequences> */
        return Result::ok($convertedString);
    }
}
