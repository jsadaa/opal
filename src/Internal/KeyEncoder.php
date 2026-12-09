<?php

declare(strict_types = 1);

namespace Opal\Internal;

/**
 * Turns a value into an array key that keeps its type: 1, '1' and true give three keys.
 * An object gives its spl_object_id(): the only int keys, since the prefixed strings never read as numbers.
 * Keep a reference to the object for as long as its key is used, or PHP may give the id to another object.
 * Map and Sequence::unique() use it.
 *
 * @internal
 */
final class KeyEncoder
{
    /**
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     */
    public static function encode(mixed $value): int | string
    {
        return match (true) {
            \is_int($value) => 'i:' . $value,
            \is_string($value) => 's:' . $value,
            \is_float($value) => 'f:' . self::floatKey($value),
            \is_bool($value) => 'b:' . ($value ? '1' : '0'),
            $value === null => 'n:',
            \is_array($value) => 'a:' . \serialize($value),
            \is_object($value) => \spl_object_id($value),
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
