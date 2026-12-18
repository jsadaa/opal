<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Internal\KeyEncoder;
use Opal\Option\Option;

/**
 * Key-value collection with unique keys, types checked by Psalm only.
 * Scalar keys compare by type and value, array keys by value, object keys by identity.
 * All NANs make one key, and -0.0 is 0.0.
 * Iterates in insertion order: replacing a value keeps the key's place.
 * The Map keeps a reference to each object key so that its spl_object_id() stays unique.
 *
 * @template K
 * @template V
 * @psalm-immutable
 * @template-implements \IteratorAggregate<int, array{K, V}>
 */
final readonly class Map implements \Countable, \IteratorAggregate
{
    /**
     * Indexed by KeyEncoder::encode() of the key. Methods compute an object's key with spl_object_id()
     * themselves, as KeyEncoder does, to save a function call per lookup.
     *
     * @var array<int|string, array{K, V}>
     */
    private array $entries;

    /** @param array<int|string, array{K, V}> $entries */
    private function __construct(array $entries)
    {
        $this->entries = $entries;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Map' => \array_values($this->entries)];
    }

    /**
     * @template A
     * @template B
     * @param A $key
     * @param B $value
     * @psalm-pure
     * @return self<A, B>
     */
    public static function of(mixed $key, mixed $value): self
    {
        $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);

        return new self([$slot => [$key, $value]]);
    }

    /**
     * @template A
     * @template B
     * @param array<A> $keys
     * @param B $value
     * @psalm-pure
     * @return self<A, B>
     */
    public static function fromKeys(array $keys, mixed $value): self
    {
        $entries = [];

        foreach ($keys as $key) {
            $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);
            $entries[$slot] = [$key, $value];
        }

        return new self($entries);
    }

    /**
     * A later pair replaces an earlier one with the same key.
     *
     * @template A
     * @template B
     * @param Pair<A, B> ...$pairs
     * @psalm-pure
     * @return self<A, B>
     */
    public static function fromPairs(Pair ...$pairs): self
    {
        /** @var array<int|string, array{A, B}> $entries */
        $entries = [];

        foreach ($pairs as $pair) {
            /** @var A $key */
            $key = $pair->first();
            /** @var B $value */
            $value = $pair->second();
            $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);

            $entries[$slot] = [$key, $value];
        }

        return new self($entries);
    }

    /**
     * @template A
     * @template B
     * @return self<A, B>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self([]);
    }

    /** @return self<K, V> */
    public function clear(): self
    {
        return self::new();
    }

    /** @param K $key */
    public function containsKey(mixed $key): bool
    {
        $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);

        return \array_key_exists($slot, $this->entries);
    }

    /**
     * Compares with ===.
     *
     * @param V $value
     */
    public function containsValue(mixed $value): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry[1] === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(K, V): bool $predicate
     * @return self<K, V>
     */
    public function filter(callable $predicate): self
    {
        /** @var array<int|string, array{K, V}> $kept */
        $kept = [];

        foreach ($this->entries as $slot => $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($entry[0], $entry[1])) {
                $kept[$slot] = $entry;
            }
        }

        return new self($kept);
    }

    /**
     * @template U
     * @param callable(K, V): U $mapper
     * @return self<K, U>
     */
    public function map(callable $mapper): self
    {
        /** @var array<int|string, array{K, U}> $mapped */
        $mapped = [];

        foreach ($this->entries as $slot => $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            $mapped[$slot] = [$entry[0], $mapper($entry[0], $entry[1])];
        }

        return new self($mapped);
    }

    /**
     * Merges the returned Maps; a later entry replaces an earlier one with the same key.
     *
     * @template U
     * @param callable(K, V): self<K, U> $mapper
     * @return self<K, U>
     */
    public function flatMap(callable $mapper): self
    {
        /** @var array<int|string, array{K, U}> $merged */
        $merged = [];

        foreach ($this->entries as $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            foreach ($mapper($entry[0], $entry[1])->entries as $slot => $mappedEntry) {
                $merged[$slot] = $mappedEntry;
            }
        }

        return new self($merged);
    }

    /** @param callable(K, V): void $callback */
    public function forEach(callable $callback): void
    {
        foreach ($this->entries as $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($entry[0], $entry[1]);
        }
    }

    /**
     * @template U
     * @param callable(U, K, V): U $reducer
     * @param U $initial
     * @return U
     */
    public function fold(callable $reducer, mixed $initial): mixed
    {
        $carry = $initial;

        foreach ($this->entries as $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            $carry = $reducer($carry, $entry[0], $entry[1]);
        }

        return $carry;
    }

    /**
     * @param K $key
     * @return Option<V>
     */
    public function get(mixed $key): Option
    {
        $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);

        return match (true) {
            isset($this->entries[$slot]) => Option::some($this->entries[$slot][1]),
            default => Option::none(),
        };
    }

    /**
     * Replaces the value if the key exists.
     *
     * @param K $key
     * @param V $value
     * @return self<K, V>
     */
    public function add(mixed $key, mixed $value): self
    {
        $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);
        $entries = $this->entries;
        $entries[$slot] = [$key, $value];

        return new self($entries);
    }

    /**
     * @param K $key
     * @return self<K, V>
     */
    public function remove(mixed $key): self
    {
        $slot = \is_object($key) ? \spl_object_id($key) : KeyEncoder::encode($key);

        if (!isset($this->entries[$slot])) {
            return $this;
        }

        $entries = $this->entries;
        unset($entries[$slot]);

        return new self($entries);
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /** @return Set<K> */
    public function keys(): Set
    {
        return Set::fromArray(\array_column($this->entries, 0));
    }

    /** @return Sequence<V> */
    public function values(): Sequence
    {
        return Sequence::fromArray(\array_column($this->entries, 1));
    }

    /**
     * Same keys, values compared with ===.
     *
     * @param self<K, V> $other
     */
    public function eq(self $other): bool
    {
        if ($this->size() !== $other->size()) {
            return false;
        }

        foreach ($this->entries as $slot => $entry) {
            if (!isset($other->entries[$slot]) || $other->entries[$slot][1] !== $entry[1]) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param callable(K, V): bool $predicate
     * @return Option<Pair<K, V>>
     */
    public function find(callable $predicate): Option
    {
        foreach ($this->entries as $entry) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($entry[0], $entry[1])) {
                return Option::some(Pair::of($entry[0], $entry[1]));
            }
        }

        return Option::none();
    }

    /**
     * $other wins on shared keys.
     *
     * @param self<K, V> $other
     * @return self<K, V>
     */
    public function append(self $other): self
    {
        return new self(\array_replace($this->entries, $other->entries));
    }

    public function size(): int
    {
        return \count($this->entries);
    }

    #[\Override]
    public function count(): int
    {
        return $this->size();
    }

    /**
     * @return \Generator<int, array{K, V}>
     * @psalm-suppress ImpureMethodCall
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        foreach ($this->entries as $entry) {
            yield $entry;
        }
    }

    /** @return array<array{K, V}> */
    public function toArray(): array
    {
        return \array_values($this->entries);
    }

    /** @return Iter<Pair<K, V>> */
    public function toIter(): Iter
    {
        $entries = $this->entries;

        return Iter::fromGenerator(static function() use ($entries): \Generator {
            foreach ($entries as [$key, $value]) {
                yield Pair::of($key, $value);
            }
        });
    }
}
