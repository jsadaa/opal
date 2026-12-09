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
            \is_float($value) => 'f:' . self::floatKey($value),
            \is_bool($value) => 'b:' . ($value ? '1' : '0'),
            $value === null => 'n:',
            \is_array($value) => 'a:' . \serialize($value),
            \is_object($value) => 'o:' . \spl_object_id($value),
            \is_resource($value) => 'r:' . \get_resource_id($value),
            default => 'x:' . \serialize($value),
        };
    }

    /**
     * The exact bits: (string) rounds to 14 digits, so 0.1 + 0.2 and 0.3 would collide.
     * All NANs make one key and -0.0 is 0.0, as with OrderedFloat in Rust or Map in JavaScript.
     *
     * @psalm-pure
     */
    private static function floatKey(float $value): string
    {
        if (\is_nan($value)) {
            return 'NAN';
        }

        // 0.0 === -0.0, but their sign bits differ.
        return \pack('E', $value === 0.0 ? 0.0 : $value);
    }
}
