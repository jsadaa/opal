<?php

declare(strict_types = 1);

namespace Opal\Fmt;

use Opal\Fmt\Exception\FormatError;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * String formatting with positional and named placeholders.
 *
 * Inspired by Rust's `format!` macro, adapted to PHP's ecosystem.
 * Positional placeholders `{}` consume arguments in order.
 * Named placeholders `{name}` use PHP named arguments.
 * Literal braces are escaped as `{{` and `}}`.
 *
 * @psalm-immutable
 */
final readonly class Fmt
{
    /**
     * Formats a string template with positional or named arguments.
     *
     * Arguments must be scalar types or implement \Stringable.
     *
     * @param string $template The format template
     * @param mixed ...$args The values to interpolate (positional and/or named)
     * @throws FormatError If a placeholder cannot be resolved or not enough positional arguments
     * @return Str A new Str instance with placeholders replaced
     */
    public static function str(string $template, mixed ...$args): Str
    {
        /** @var Result<Str, FormatError> $result */
        $result = self::tryStr($template, ...$args);

        if ($result->isErr()) {
            throw $result->unwrapErr();
        }

        return $result->unwrap();
    }

    /**
     * Formats a string template with positional or named arguments, returning a Result.
     *
     * Same behavior as str() but returns Err(FormatError) instead of throwing.
     *
     * @param string $template The format template
     * @param mixed ...$args The values to interpolate (positional and/or named)
     * @return Result<Str, FormatError>
     */
    public static function tryStr(string $template, mixed ...$args): Result
    {
        /** @var list<mixed> $positionalArgs */
        $positionalArgs = [];
        /** @var array<string, mixed> $namedArgs */
        $namedArgs = [];

        /** @psalm-suppress MixedAssignment */
        foreach ($args as $key => $value) {
            if (\is_int($key)) {
                $positionalArgs[] = $value;
            } else {
                $namedArgs[$key] = $value;
            }
        }

        $positionalIndex = 0;
        $formatError = null;

        // A single pass over the template: inserted values are never scanned for placeholders.
        /** @psalm-suppress ImpureFunctionCall */
        $result = \preg_replace_callback(
            '/\{\{|\}\}|\{([^{}]*)\}/',
            static function(array $match) use ($positionalArgs, $namedArgs, &$positionalIndex, &$formatError): string {
                /** @var int $positionalIndex */
                /** @var FormatError|null $formatError */
                if ($formatError !== null) {
                    return '';
                }

                if ($match[0] === '{{') {
                    return '{';
                }

                if ($match[0] === '}}') {
                    return '}';
                }

                $name = $match[1];

                if ($name === '') {
                    if ($positionalIndex >= \count($positionalArgs)) {
                        $formatError = new FormatError(
                            \sprintf('Not enough positional arguments: placeholder at index %d has no matching argument', $positionalIndex),
                        );

                        return '';
                    }

                    /** @psalm-suppress MixedAssignment */
                    $value = $positionalArgs[$positionalIndex];
                    $positionalIndex++;
                } elseif (\array_key_exists($name, $namedArgs)) {
                    /** @psalm-suppress MixedAssignment */
                    $value = $namedArgs[$name];
                } else {
                    return $match[0];
                }

                $resolved = self::tryResolveArg($value);

                if ($resolved === null) {
                    $formatError = new FormatError(
                        \sprintf('Cannot format value of type %s: must be scalar or implement \\Stringable', \get_debug_type($value)),
                    );

                    return '';
                }

                return $resolved;
            },
            $template,
        );

        /** @var FormatError|null $formatError */
        if ($formatError !== null) {
            /** @var Result<Str, FormatError> */
            return Result::err($formatError);
        }

        if ($result === null) {
            /** @var Result<Str, FormatError> */
            return Result::err(new FormatError('Internal regex error while parsing format template'));
        }

        /** @var Result<Str, FormatError> */
        return Result::ok(Str::of($result));
    }

    /**
     * Resolves a format argument to its string representation, or null on failure.
     *
     * @param mixed $value The value to resolve
     * @return string|null The string representation, or null if the value cannot be converted
     *
     * @psalm-pure
     */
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
