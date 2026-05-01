<?php

declare(strict_types = 1);

namespace Opal\Internal;

/**
 * Encodes any PHP value into a deterministic, type-prefixed string key.
 *
 * Used by collection types (Map, Sequence::unique) to deduplicate values in a
 * type-aware way: `1`, `'1'`, and `true` are encoded distinctly so they never
 * collide when used as dedup keys.
 *
 * @internal
 */
final class KeyEncoder
{
    /**
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     */
    public static function encode(mixed $value): string
    {
        return match (true) {
            \is_int($value) => 'i:' . $value,
            \is_string($value) => 's:' . $value,
            \is_float($value) => 'f:' . (string) $value,
            \is_bool($value) => 'b:' . ($value ? '1' : '0'),
            $value === null => 'n:',
            \is_array($value) => 'a:' . \serialize($value),
            \is_object($value) => 'o:' . \spl_object_id($value),
            \is_resource($value) => 'r:' . \get_resource_id($value),
            default => 'x:' . \serialize($value),
        };
    }
}
