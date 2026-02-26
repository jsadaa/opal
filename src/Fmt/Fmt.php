<?php

declare(strict_types = 1);

namespace Opal\Fmt;

use Opal\Fmt\Exception\FormatError;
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
        // Protect escaped braces with sentinel values (multi-null-byte sequences to avoid collision)
        $sentinelOpen = "\x00\x00\x01";
        $sentinelClose = "\x00\x00\x02";
        $result = \str_replace(['{{', '}}'], [$sentinelOpen, $sentinelClose], $template);

        // Replace named placeholders {name} first
        /** @psalm-suppress MixedAssignment */
        foreach ($args as $key => $value) {
            if (\is_string($key)) {
                $placeholder = '{' . $key . '}';

                if (\str_contains($result, $placeholder)) {
                    $result = \str_replace($placeholder, self::resolveArg($value), $result);
                }
            }
        }

        // Replace positional placeholders {} in order
        /** @var list<mixed> $positionalArgs */
        $positionalArgs = \array_values(\array_filter($args, static fn(mixed $_, int | string $key): bool => \is_int($key), \ARRAY_FILTER_USE_BOTH));
        $positionalIndex = 0;

        /** @psalm-suppress ImpureFunctionCall */
        $result = \preg_replace_callback('/\{\}/', static function() use ($positionalArgs, &$positionalIndex): string {
            /** @var int $positionalIndex */
            if ($positionalIndex >= \count($positionalArgs)) {
                throw new FormatError(
                    \sprintf('Not enough positional arguments: placeholder at index %d has no matching argument', $positionalIndex),
                );
            }

            /** @psalm-suppress MixedAssignment */
            $value = $positionalArgs[$positionalIndex];
            $positionalIndex++;

            return self::resolveArg($value);
        }, $result);

        if ($result === null) {
            return Str::of($template);
        }

        // Restore escaped braces
        $result = \str_replace([$sentinelOpen, $sentinelClose], ['{', '}'], $result);

        return Str::of($result);
    }

    /**
     * Resolves a format argument to its string representation.
     *
     * @param mixed $value The value to resolve
     * @throws FormatError If the value cannot be converted to string
     * @return string The string representation
     *
     * @psalm-pure
     */
    private static function resolveArg(mixed $value): string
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

        throw new FormatError(
            \sprintf('Cannot format value of type %s: must be scalar or implement \\Stringable', \get_debug_type($value)),
        );
    }
}
