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
        $result = self::tryStr($template, ...$args);

        if ($result->isErr()) {
            throw $result->unwrapErr();
        }

        return $result->unwrap();
    }

    /**
     * Like str(), with Err(FormatError) instead of an exception.
     *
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
            '/\{\{|\}\}|\{([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)?\}/',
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

                $name = $match[1] ?? '';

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
                    $formatError = new FormatError(\sprintf('No argument for the placeholder {%s}', $name));

                    return '';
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
            return Result::err($formatError);
        }

        if ($result === null) {
            return Result::err(new FormatError('Internal regex error while parsing format template'));
        }

        return Result::ok(Str::from($result));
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
