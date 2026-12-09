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
use Opal\Type\Str\Exception\UnknownEncoding;

/**
 * Immutable UTF-8 string. Sizes and positions count code points, not grapheme clusters.
 * Str::of() neither validates nor converts: check with isValidUtf8(), convert with forceUtf8().
 * Regex methods take a PCRE pattern with delimiters and add the u modifier when missing.
 * The is*() checks are false on an empty string, except isAscii().
 *
 * @psalm-immutable
 */
final readonly class Str implements \Stringable
{
    private const string UTF8 = 'UTF-8';

    /** Unicode separators, \s, zero-width characters and BOM. */
    private const string UNICODE_WHITESPACE = '[\p{Z}\s\x{200B}-\x{200D}\x{FEFF}]';

    /** PCRE closes a pattern opened with a bracket by the matching bracket. */
    private const array BRACKET_DELIMITERS = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'];

    private string $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Str' => $this->value];
    }

    /** @psalm-pure */
    public static function of(
        string $value,
    ): self {
        return new self($value);
    }

    /** @psalm-pure */
    public static function new(): self
    {
        return new self('');
    }

    public function clear(): self
    {
        return self::new();
    }

    public function size(): int
    {
        return \mb_strlen($this->value, self::UTF8);
    }

    public function byteSize(): int
    {
        return \strlen($this->value);
    }

    /**
     * Returns the string unchanged if $offset is outside [0, size()].
     *
     * @param int<0, max>|Integer $offset
     */
    public function insertAt(
        int | Integer $offset,
        self | string $value,
    ): self {
        $offset = $offset instanceof Integer ? $offset->toInt() : $offset;

        if ($offset < 0 || $offset > $this->size()) {
            return new self($this->value);
        }

        $value = $value instanceof self ? $value->value : $value;

        $before = \mb_substr($this->value, 0, $offset, self::UTF8);
        $after = \mb_substr($this->value, $offset, null, self::UTF8);

        $newString = $before . $value . $after;

        return new self($newString);
    }

    public function append(self | string $other): self
    {
        $other = $other instanceof self ? $other->value : $other;
        $newValue = $this->value . $other;

        return new self($newValue);
    }

    public function prepend(self | string $other): self
    {
        $other = $other instanceof self ? $other->value : $other;
        $newValue = $other . $this->value;

        return new self($newValue);
    }

    public function isEmpty(): bool
    {
        return $this->value === '';
    }

    /**
     * Returns the string unchanged if $index is out of bounds.
     *
     * @param int<0, max>|Integer $index
     */
    public function removeAt(int | Integer $index): self
    {
        $index = $index instanceof Integer ? $index->toInt() : $index;

        if ($index < 0 || $index >= $this->size()) {
            return new self($this->value);
        }

        $before = \mb_substr($this->value, 0, $index, self::UTF8);
        $after = \mb_substr($this->value, $index + 1, null, self::UTF8);
        $newValue = $before . $after;

        return new self($newValue);
    }

    /** @return Result<self, RegexError> */
    public function removeMatches(string | self $pattern): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            return Result::ok(new self($this->value));
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        /** @psalm-suppress ImpureFunctionCall */
        \error_clear_last();
        /** @var string|null $newValue */
        $newValue = @\preg_replace($pattern, '', $this->value);

        if ($newValue === null) {
            return Result::err(self::regexError());
        }

        return Result::ok(new self($newValue));
    }

    /** @param int<0, max>|Integer $length */
    public function truncate(int | Integer $length): self
    {
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($length < 0) {
            return new self($this->value);
        }

        if ($length === 0) {
            return self::new();
        }

        if ($length >= $this->size()) {
            return new self($this->value);
        }

        return new self(\mb_substr($this->value, 0, $length, self::UTF8));
    }

    /** Replaces every literal occurrence. Unchanged if $search is ''. */
    public function replace(string | self $search, string | self $replace): self
    {
        $search = $search instanceof self ? $search->toString() : $search;
        $replace = $replace instanceof self ? $replace->toString() : $replace;

        if ($search === '') {
            return new self($this->value);
        }

        return new self(\str_replace($search, $replace, $this->value));
    }

    /** @return Result<self, RegexError> */
    public function replaceRegex(string | self $pattern, string | self $replace): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;
        $replace = $replace instanceof self ? $replace->toString() : $replace;

        if ($pattern === '') {
            return Result::ok(new self($this->value));
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        /** @psalm-suppress ImpureFunctionCall */
        \error_clear_last();
        /** @var string|null $result */
        $result = @\preg_replace($pattern, $replace, $this->value);

        if ($result === null) {
            return Result::err(self::regexError());
        }

        return Result::ok(new self($result));
    }

    /** @return Sequence<int> */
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
     * One Char per code point: a decomposed character gives several.
     *
     * @return Sequence<Char>
     */
    public function chars(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<Char> */
            return Sequence::new();
        }

        $chars = \mb_str_split($this->value, 1, self::UTF8);

        /** @var Sequence<Char> */
        return Sequence::ofArray($chars)->map(static fn(string $char) => Char::of($char));
    }

    /**
     * split('') gives the characters.
     *
     * @return Sequence<Str>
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
            $parts = \explode($delimiter, $this->value);
        }

        /** @var Sequence<Str> */
        return Sequence::ofArray($parts)->map(
            static fn(string $part) => Str::of($part),
        );
    }

    /**
     * $index is clamped to [0, size()].
     *
     * @param int<0, max>|Integer $index
     * @return Pair<Str, Str>
     */
    public function splitAt(int | Integer $index): Pair
    {
        $index = $index instanceof Integer ? $index->toInt() : $index;
        $index = \max(0, \min($index, $this->size()));

        $before = \mb_substr($this->value, 0, $index, self::UTF8);
        $after = \mb_substr($this->value, $index, null, self::UTF8);

        return Pair::of(new self($before), new self($after));
    }

    /**
     * Splits on Unicode whitespace and drops empty parts.
     *
     * @return Sequence<Str>
     */
    public function splitWhitespace(): Sequence
    {
        if ($this->isEmpty()) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        $pattern = '/' . self::UNICODE_WHITESPACE . '+/u';
        $parts = \preg_split($pattern, $this->value, -1, \PREG_SPLIT_NO_EMPTY);

        // preg_split() returns false on invalid UTF-8, which Str::of() lets through: same fallback as lines().
        if (!\is_array($parts)) {
            /** @var Sequence<Str> */
            return Sequence::new();
        }

        /** @var Sequence<Str> */
        return Sequence::ofArray($parts)->map(
            static fn(string $part) => Str::of($part),
        );
    }

    /**
     * Unchanged if already $targetLength long or if $padString is ''.
     *
     * @param int<0, max>|Integer $targetLength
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
     * Unchanged if already $targetLength long or if $padString is ''.
     *
     * @param int<0, max>|Integer $targetLength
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

    public function toLowercase(): self
    {
        return new self(\mb_strtolower($this->value, self::UTF8));
    }

    public function toUppercase(): self
    {
        return new self(\mb_strtoupper($this->value, self::UTF8));
    }

    public function trim(): self
    {
        $pattern = '/^' . self::UNICODE_WHITESPACE . '+|' . self::UNICODE_WHITESPACE . '+$/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    public function trimStart(): self
    {
        $pattern = '/^' . self::UNICODE_WHITESPACE . '+/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    public function trimEnd(): self
    {
        $pattern = '/' . self::UNICODE_WHITESPACE . '+$/u';
        $trimmed = \preg_replace($pattern, '', $this->value);

        return new self($trimmed ?? $this->value);
    }

    /** @param int<0, max>|Integer $count */
    public function repeat(int | Integer $count): self
    {
        $count = $count instanceof Integer ? $count->toInt() : $count;
        $count = \max(0, $count);

        if ($count === 0 || $this->isEmpty()) {
            return self::new();
        }

        return new self(\str_repeat($this->value, $count));
    }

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

    /** True for ''. */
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

    /** True for ''. */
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
     * Returns the string unchanged if $start is outside [0, size()].
     *
     * @param int<0, max>|Integer $start
     * @param int<0, max>|Integer $length
     */
    public function replaceRange(
        int | Integer $start,
        int | Integer $length,
        string | self $replacement,
    ): self {
        $start = $start instanceof Integer ? $start->toInt() : $start;
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($start < 0 || $start > $this->size() || $length < 0) {
            return new self($this->value);
        }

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
     * Breaks between words and cuts words longer than $width. Runs of whitespace,
     * line breaks included, become one space. With $width <= 3, cuts every $width characters.
     *
     * @param int<1, max>|Integer $width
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

        if ($width <= 3) {
            return $this->wrapSmallWidth($width, $break);
        }

        $result = '';
        $words = \preg_split('/\s+/u', $this->value, -1, \PREG_SPLIT_NO_EMPTY);

        if ($words === false) {
            return new self($this->value);
        }

        $lineLength = 0;
        $isFirstWord = true;

        foreach ($words as $word) {
            $wordLength = \mb_strlen($word, self::UTF8);

            if ($wordLength > $width) {
                if (!$isFirstWord && $lineLength > 0) {
                    $result .= $break;
                }

                $result .= $this->wrapLongWord($word, $width, $break);
                $lineLength = \mb_strlen(\mb_substr($word, $wordLength - ($wordLength % $width), null, self::UTF8), self::UTF8);

                if ($lineLength === 0 && $wordLength > 0) {
                    $lineLength = $width;
                }
                $isFirstWord = false;

                continue;
            }

            if (!$isFirstWord && $lineLength + 1 + $wordLength > $width) {
                $result .= $break;
                $result .= $word;
                $lineLength = $wordLength;
            } else {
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
     * Digits with an optional sign; leading zeros allowed.
     *
     * @return Result<int, ParseError>
     */
    public function parseInt(): Result
    {
        if ($this->isEmpty()) {
            return Result::err(
                new ParseError('Cannot convert empty string to integer - string must contain numeric digits'),
            );
        }

        if (!\preg_match('/\A([+-]?)0*(\d+)\z/', $this->value, $matches)) {
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid integer - must be a whole number with optional sign', $this->value),
                ),
            );
        }

        [, $sign, $digits] = $matches;
        $limit = $sign === '-' ? '9223372036854775808' : '9223372036854775807';

        // Compared as strings: the value may not fit in an int, and numeric strings compare as floats.
        if (\strlen($digits) > \strlen($limit) || (\strlen($digits) === \strlen($limit) && \strcmp($digits, $limit) > 0)) {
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

        $value = (int) ($sign . $digits);

        return Result::ok($value);
    }

    /**
     * Accepts what is_numeric() accepts.
     *
     * @return Result<float, ParseError>
     */
    public function parseFloat(): Result
    {
        if ($this->isEmpty()) {
            return Result::err(
                new ParseError('Cannot convert empty string to float - string must contain a numeric value'),
            );
        }

        if (!\is_numeric($this->value)) {
            return Result::err(
                new ParseError(
                    \sprintf('String "%s" does not represent a valid float - expected format is [-+]?[0-9]*\.?[0-9]+', $this->value),
                ),
            );
        }

        $floatValue = (float) $this->value;

        if (\is_infinite($floatValue)) {
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" is too large for a float (resulted in INF)', $this->value),
                ),
            );
        }

        if (\is_nan($floatValue)) {
            return Result::err(
                new ParseError(
                    \sprintf('Value "%s" resulted in NaN which is not a valid float', $this->value),
                ),
            );
        }

        return Result::ok($floatValue);
    }

    /**
     * true/1 and false/0, case-insensitive.
     *
     * @return Result<bool, ParseError>
     */
    public function parseBool(): Result
    {
        if ($this->isEmpty()) {
            return Result::err(
                new ParseError('Cannot convert empty string to boolean - expected values: true/false, 1/0'),
            );
        }

        $lower = \mb_strtolower($this->value, self::UTF8);

        if (\in_array($lower, ['true', '1'], true)) {
            return Result::ok(true);
        }

        if (\in_array($lower, ['false', '0'], true)) {
            return Result::ok(false);
        }

        return Result::err(
            new ParseError(
                \sprintf('String "%s" does not represent a valid boolean - expected values: true/false, 1/0', $this->value),
            ),
        );
    }

    /** True for ''. */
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

    /** @return Result<Sequence<Str>, RegexError> */
    public function matches(string | self $pattern): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            return Result::ok(Sequence::new());
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        $matches = [];
        /** @psalm-suppress ImpureFunctionCall */
        \error_clear_last();

        if (@\preg_match_all($pattern, $this->value, $matches) === false) {
            return Result::err(self::regexError());
        }

        return Result::ok(Sequence::ofArray($matches[0])->map(
            static fn(string $match) => Str::of($match),
        ));
    }

    /**
     * Positions count code points.
     *
     * @return Result<Sequence<Pair<int<0, max>, Str>>, RegexError>
     */
    public function matchIndices(string | self $pattern): Result
    {
        $pattern = $pattern instanceof self ? $pattern->toString() : $pattern;

        if ($pattern === '') {
            return Result::ok(Sequence::new());
        }

        /** @var non-empty-string $pattern */
        $pattern = self::ensureUtf8Pattern($pattern);

        $matches = [];
        $offsets = [];
        /** @psalm-suppress ImpureFunctionCall */
        \error_clear_last();

        // Use preg_match_all with PREG_OFFSET_CAPTURE to get byte offsets
        if (
            @\preg_match_all(
                $pattern,
                $this->value,
                $matches,
                \PREG_OFFSET_CAPTURE,
            ) === false
        ) {
            return Result::err(self::regexError());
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

        return Result::ok(Sequence::ofArray($offsets));
    }

    /** @param callable(string): string $mapper */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return self::of($mapper($this->value));
    }

    /**
     * $form is NFC, NFD, NFKC or NFKD.
     *
     * @param non-empty-string $form
     * @return Result<self, NormalizationError|InvalidNormalizationForm|\RuntimeException>
     */
    public function normalize(string $form = 'NFC'): Result
    {
        if (!\extension_loaded('intl')) {
            return Result::err(new \RuntimeException('The intl extension is required for Unicode normalization'));
        }

        $validForms = ['NFC', 'NFD', 'NFKC', 'NFKD'];

        if (!\in_array($form, $validForms, true)) {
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
            return Result::ok(new self($this->value));
        }

        $normalized = \normalizer_normalize(
            $this->value,
            $formConstants[$form],
        );

        if ($normalized === false) {
            return Result::err(new NormalizationError('Unicode normalization failed'));
        }

        return Result::ok(new self($normalized));
    }

    public function isValidUtf8(): bool
    {
        return self::isUtf8($this->value);
    }

    /** Escapes every character as \u{hex}; invalid UTF-8 becomes \u{FFFD}. */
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

    /** Like escapeUnicode(), but keeps printable ASCII (32 to 126). */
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
     * None if $start is outside [0, size()). $length is cut at the end of the string.
     *
     * @param int<0, max>|Integer $start
     * @param int<0, max>|Integer $length
     * @return Option<self>
     */
    public function getRange(int | Integer $start, int | Integer $length): Option
    {
        $startInt = $start instanceof Integer ? $start->toInt() : $start;
        $lengthInt = $length instanceof Integer ? $length->toInt() : $length;
        $size = $this->size();

        if ($startInt < 0 || $startInt >= $size || $lengthInt < 0) {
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
     * @param int<0, max>|Integer $index
     * @return Option<Char>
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
     * Position of the first occurrence. find('') is Some(0).
     *
     * @return Option<int>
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

    /** True for an empty string. */
    public function isAscii(): bool
    {
        if ($this->isEmpty()) {
            return true;
        }

        // Native byte scan; Char::isAscii uses mb_ord since it has a single codepoint.
        return !\preg_match('/[\x80-\xFF]/', $this->value);
    }

    /** Uses is_numeric(): integers, floats and scientific notation. */
    public function isNumeric(): bool
    {
        return \is_numeric($this->value);
    }

    public function isAsciiAlphabetic(): bool
    {
        return $this->value !== '' && \ctype_alpha($this->value);
    }

    public function isAsciiAlphanumeric(): bool
    {
        return $this->value !== '' && \ctype_alnum($this->value);
    }

    /** Rejects signs and decimal points, unlike isNumeric(). */
    public function isAsciiDigit(): bool
    {
        return $this->value !== '' && \ctype_digit($this->value);
    }

    public function isAsciiWhitespace(): bool
    {
        return $this->value !== '' && \ctype_space($this->value);
    }

    public function isAlphabetic(): bool
    {
        return $this->allCharsMatch(\IntlChar::isalpha(...));
    }

    public function isAlphanumeric(): bool
    {
        return $this->allCharsMatch(\IntlChar::isalnum(...));
    }

    public function isDigit(): bool
    {
        return $this->allCharsMatch(\IntlChar::isdigit(...));
    }

    public function isWhitespace(): bool
    {
        return $this->allCharsMatch(\IntlChar::isWhitespace(...));
    }

    public function isPunctuation(): bool
    {
        return $this->allCharsMatch(\IntlChar::ispunct(...));
    }

    public function isControl(): bool
    {
        return $this->allCharsMatch(\IntlChar::iscntrl(...));
    }

    public function isPrintable(): bool
    {
        return $this->allCharsMatch(\IntlChar::isprint(...));
    }

    public function isHexadecimal(): bool
    {
        return $this->allCharsMatch(\IntlChar::isxdigit(...));
    }

    public function isLowercase(): bool
    {
        return $this->value !== '' && \mb_strtolower($this->value, self::UTF8) === $this->value;
    }

    public function isUppercase(): bool
    {
        return $this->value !== '' && \mb_strtoupper($this->value, self::UTF8) === $this->value;
    }

    /**
     * Splits on 
     * , \r
     *  and \r. A trailing line break gives a last empty line.
     *
     * @return Sequence<Str>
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

    /** @param int<0, max>|Integer $length */
    public function take(int | Integer $length): self
    {
        $length = $length instanceof Integer ? $length->toInt() : $length;

        if ($length < 0) {
            return new self($this->value);
        }

        if ($length === 0 || $this->isEmpty()) {
            return self::new();
        }

        $value = \mb_substr($this->value, 0, $length, self::UTF8);

        return new self($value);
    }

    /** @param int<0, max>|Integer $length */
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

    public function eq(self | string $other): bool
    {
        $other = $other instanceof self ? $other->value : $other;

        return $this->value === $other;
    }

    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Without $sourceEncoding, detects among UTF-8, ASCII, ISO-8859-1, Windows-1252, ISO-8859-15,
     * Windows-1251, ISO-8859-2, ISO-8859-5, ISO-8859-9, Shift_JIS and GB2312. Strips a UTF-8 BOM.
     * Err(InvalidSourceCharacters) when the string is not valid in the source encoding: nothing is replaced silently.
     * Err(UnknownEncoding) when mbstring does not know $sourceEncoding.
     *
     * @param non-empty-string|null $sourceEncoding
     * @return Result<Str, InvalidSourceCharacters|InvalidUTF8Sequences|UnknownEncoding>
     * @psalm-suppress ImpureMethodCall
     */
    public function forceUtf8(?string $sourceEncoding = null): Result
    {
        return $this->encode($this->value, $sourceEncoding)->map(static fn(string $encoded) => Str::of($encoded));
    }

    /**
     * @param callable(int): ?bool $predicate
     * @psalm-suppress ImpureFunctionCall
     * @psalm-suppress ImpureMethodCall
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

    /** @psalm-pure */
    private static function isUtf8(string $value): bool
    {
        return \mb_check_encoding($value, self::UTF8);
    }

    /**
     * mbstring has no query that answers without throwing: an unknown name raises a ValueError.
     *
     * @psalm-pure
     */
    private static function isKnownEncoding(string $name): bool
    {
        try {
            return \mb_check_encoding('', $name);
        } catch (\ValueError) {
            return false;
        }
    }

    /** @psalm-pure */
    private static function ensureUtf8Pattern(string $pattern): string
    {
        if ($pattern === '') {
            return $pattern;
        }

        $closingDelimiter = self::BRACKET_DELIMITERS[$pattern[0]] ?? $pattern[0];

        // Find the closing delimiter (last occurrence)
        $lastDelimiterPos = \strrpos($pattern, $closingDelimiter, 1);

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
     * preg_last_error_msg() reports a compilation failure as "Internal error": the detail is only in the suppressed warning.
     *
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     */
    private static function regexError(): RegexError
    {
        $warning = \error_get_last()['message'] ?? null;

        if (\preg_last_error() !== \PREG_INTERNAL_ERROR || $warning === null) {
            return new RegexError(\preg_last_error_msg());
        }

        // Drops the "preg_replace(): " prefix.
        $separator = \strpos($warning, '(): ');

        return new RegexError($separator === false ? $warning : \substr($warning, $separator + 4));
    }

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
     * @param non-empty-string|null $sourceEncoding
     * @return Result<string, InvalidSourceCharacters|InvalidUTF8Sequences|UnknownEncoding>
     */
    private function encode(
        string $value,
        ?string $sourceEncoding = null,
    ): Result {
        if ($sourceEncoding !== null && !self::isKnownEncoding($sourceEncoding)) {
            return Result::err(new UnknownEncoding(\sprintf('Unknown encoding: %s', $sourceEncoding)));
        }

        if ($value === '') {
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

        // mb_convert_encoding() would turn every invalid sequence into '?' without reporting it.
        if (!\mb_check_encoding($value, $sourceEncoding)) {
            return Result::err(new InvalidSourceCharacters(\sprintf('String is not valid %s', $sourceEncoding)));
        }

        $convertedString = \mb_convert_encoding(
            $value,
            self::UTF8,
            $sourceEncoding,
        );

        if ($convertedString === false) {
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
            return Result::err(
                new InvalidUTF8Sequences(
                    \sprintf(
                        'String contains invalid UTF-8 sequences that could not be converted. Source encoding: %s',
                        $sourceEncoding,
                    ),
                ),
            );
        }

        return Result::ok($convertedString);
    }
}
