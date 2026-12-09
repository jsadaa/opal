<?php

declare(strict_types = 1);

namespace Opal\Type;

use Opal\Result\Result;
use Opal\Type\Char\Exception\InvalidCharacter;
use Opal\Type\Char\Exception\InvalidDigit;

/**
 * Single Unicode code point, not a grapheme cluster. Classification uses IntlChar.
 *
 * @psalm-immutable
 */
final readonly class Char
{
    private const string UTF8 = 'UTF-8';

    private string $value;

    private function __construct(string $value)
    {
        $this->value = $value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Char' => $this->value];
    }

    /**
     * For a literal: throws unless $value is exactly one character. For input, use tryOf().
     *
     * @psalm-pure
     * @throws InvalidCharacter
     */
    public static function of(string $value): self
    {
        if (!self::isOneCharacter($value)) {
            throw new InvalidCharacter('Char must be a single character');
        }

        return new self($value);
    }

    /**
     * @return Result<Char, InvalidCharacter>
     * @psalm-pure
     */
    public static function tryOf(string $value): Result
    {
        if (!self::isOneCharacter($value)) {
            return Result::err(new InvalidCharacter('Char must be a single character'));
        }

        return Result::ok(new self($value));
    }

    /**
     * @param int<0, 9>|Integer $digit
     * @throws InvalidDigit
     */
    public static function ofDigit(int | Integer $digit): self
    {
        $digit = $digit instanceof Integer ? $digit->toInt() : $digit;

        if ($digit < 0 || $digit > 9) {
            throw new InvalidDigit("Digit must be between 0 and 9, got $digit");
        }

        return new self(\chr($digit + 48));
    }

    public function isAlphabetic(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isalpha($this->codepoint()) === true;
    }

    public function isDigit(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isdigit($this->codepoint()) === true;
    }

    public function isAlphanumeric(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isalnum($this->codepoint()) === true;
    }

    /** ICU definition: the no-break spaces U+00A0 and U+FEFF are not whitespace. */
    public function isWhitespace(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isWhitespace($this->codepoint()) === true;
    }

    public function isLowercase(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::islower($this->codepoint()) === true;
    }

    public function isUppercase(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isupper($this->codepoint()) === true;
    }

    public function isPunctuation(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::ispunct($this->codepoint()) === true;
    }

    public function isControl(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::iscntrl($this->codepoint()) === true;
    }

    public function isPrintable(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isprint($this->codepoint()) === true;
    }

    public function isHexadecimal(): bool
    {
        /** @psalm-suppress ImpureMethodCall */
        return \IntlChar::isxdigit($this->codepoint()) === true;
    }

    /** Code point below 128. */
    public function isAscii(): bool
    {
        return \mb_ord($this->value, self::UTF8) < 128;
    }

    /** Simple case mapping, one code point to one: ß stays ß, where Str::toUppercase() gives SS. */
    public function toUppercase(): self
    {
        /**
         * @psalm-suppress ImpureMethodCall
         * @var string $upper A valid character always maps to a string
         */
        $upper = \IntlChar::toupper($this->value);

        return new self($upper);
    }

    /** Simple case mapping, one code point to one: İ gives i, where Str::toLowercase() adds a combining dot. */
    public function toLowercase(): self
    {
        /**
         * @psalm-suppress ImpureMethodCall
         * @var string $lower A valid character always maps to a string
         */
        $lower = \IntlChar::tolower($this->value);

        return new self($lower);
    }

    public function toString(): string
    {
        return $this->value;
    }

    /** @psalm-suppress ImpureMethodCall */
    private function codepoint(): int
    {
        /** @var int Constructor validates single character, so ord() cannot return null */
        return \IntlChar::ord($this->value);
    }

    /** @psalm-pure */
    private static function isOneCharacter(string $value): bool
    {
        // mb_strlen() counts an invalid byte as one character.
        return \mb_check_encoding($value, self::UTF8) && \mb_strlen($value, self::UTF8) === 1;
    }
}
