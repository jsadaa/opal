<?php

declare(strict_types = 1);

namespace Opal\Fmt;

use Opal\Fmt\Exception\FormatError;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * {} and {name} formatting, after Rust's format!. {{ and }} are literal braces.
 *
 * @psalm-immutable
 */
final readonly class Fmt
{
    /**
     * A placeholder is {} or {name}, name being a PHP identifier: other braces, such as {"a": 1}, are text.
     * Throws on a placeholder without argument, or on an argument that is neither scalar, null nor Stringable.
     * Extra arguments are ignored.
     *
     * @throws FormatError
     */
    public static function str(string $template, mixed ...$args): Str
    {
        return Str::from(self::format($template, $args));
    }

    /**
     * Like str(), with Err(FormatError) instead of an exception.
     *
     * @return Result<Str, FormatError>
     */
    public static function tryStr(string $template, mixed ...$args): Result
    {
        try {
            return Result::ok(Str::from(self::format($template, $args)));
        } catch (FormatError $error) {
            return Result::err($error);
        }
    }

    /**
     * A single pass over the template: inserted values are never scanned for placeholders.
     * The first error stops it: preg_replace_callback() lets the exception through.
     *
     * @param array<array-key, mixed> $args Positional arguments under 0, 1…, named ones under their name.
     * @throws FormatError
     */
    private static function format(string $template, array $args): string
    {
        $position = 0;

        /** @psalm-suppress ImpureFunctionCall */
        $formatted = \preg_replace_callback(
            '/\{\{|\}\}|\{([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)?\}/',
            static function(array $match) use ($args, &$position): string {
                /** @var int $position */
                return match ($match[0]) {
                    '{{' => '{',
                    '}}' => '}',
                    '{}' => self::argument($args, $position++),
                    default => self::argument($args, $match[1] ?? ''),
                };
            },
            $template,
        );

        return $formatted ?? throw new FormatError('Internal regex error while parsing format template');
    }

    /**
     * @param array<array-key, mixed> $args
     * @throws FormatError
     */
    private static function argument(array $args, int | string $key): string
    {
        if (!\array_key_exists($key, $args)) {
            throw new FormatError(\is_int($key)
                ? \sprintf('Not enough positional arguments: placeholder at index %d has no matching argument', $key)
                : \sprintf('No argument for the placeholder {%s}', $key));
        }

        return self::tryResolveArg($args[$key]) ?? throw new FormatError(
            \sprintf('Cannot format value of type %s: must be scalar or implement \\Stringable', \get_debug_type($args[$key])),
        );
    }

    /** @psalm-pure */
    private static function tryResolveArg(mixed $value): ?string
    {
        if ($value instanceof \Stringable) {
            /** @psalm-suppress ImpureMethodCall */
            return (string) $value;
        }

        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        if (\is_scalar($value)) {
            return (string) $value;
        }

        return null;
    }
}
