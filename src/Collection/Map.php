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
    /** @var array<string, array{K, V}> */
    private array $scalars;

    /** @var array<int, array{object, V}> */
    private array $objects;

    /**
     * @param array<string, array{K, V}> $scalars
     * @param array<int, array{object, V}> $objects
     */
    private function __construct(array $scalars, array $objects)
    {
        $this->scalars = $scalars;
        $this->objects = $objects;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        $entries = [];

        foreach ($this->scalars as $pair) {
            $entries[] = [$pair[0], $pair[1]];
        }

        foreach ($this->objects as $pair) {
            $entries[] = [$pair[0], $pair[1]];
        }

        return ['Map' => $entries];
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
        if (\is_object($key)) {
            return new self([], [\spl_object_id($key) => [$key, $value]]);
        }

        return new self([KeyEncoder::encode($key) => [$key, $value]], []);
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
        $scalars = [];
        /** @var array<int, array{object, B}> $objects */
        $objects = [];

        foreach ($keys as $key) {
            if (\is_object($key)) {
                $objects[\spl_object_id($key)] = [$key, $value];
            } else {
                $scalars[KeyEncoder::encode($key)] = [$key, $value];
            }
        }

        return new self($scalars, $objects);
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
        /** @var array<string, array{A, B}> $scalars */
        $scalars = [];
        /** @var array<int, array{object, B}> $objects */
        $objects = [];

        foreach ($pairs as $pair) {
            /** @var A $key */
            $key = $pair->first();
            /** @var B $value */
            $value = $pair->second();

            if (\is_object($key)) {
                $objects[\spl_object_id($key)] = [$key, $value];
            } else {
                $scalars[KeyEncoder::encode($key)] = [$key, $value];
            }
        }

        return new self($scalars, $objects);
    }

    /**
     * @template A
     * @template B
     * @return self<A, B>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self([], []);
    }

    /** @return self<K, V> */
    public function clear(): self
    {
        return self::new();
    }

    /** @param K $key */
    public function containsKey(mixed $key): bool
    {
        if (\is_object($key)) {
            return \array_key_exists(\spl_object_id($key), $this->objects);
        }

        return \array_key_exists(KeyEncoder::encode($key), $this->scalars);
    }

    /**
     * Compares with ===.
     *
     * @param V $value
     */
    public function containsValue(mixed $value): bool
    {
        foreach ($this->scalars as $pair) {
            if ($pair[1] === $value) {
                return true;
            }
        }

        foreach ($this->objects as $pair) {
            if ($pair[1] === $value) {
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
        /** @var array<string, array{K, V}> $newScalars */
        $newScalars = [];
        /** @var array<int, array{object, V}> $newObjects */
        $newObjects = [];

        foreach ($this->scalars as $hash => $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($pair[0], $pair[1])) {
                $newScalars[$hash] = $pair;
            }
        }

        foreach ($this->objects as $id => $pair) {
            /** @var K $key */
            $key = $pair[0];
            $value = $pair[1];

            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($key, $value)) {
                $newObjects[$id] = $pair;
            }
        }

        return new self($newScalars, $newObjects);
    }

    /**
     * @template U
     * @param callable(K, V): U $mapper
     * @return self<K, U>
     */
    public function map(callable $mapper): self
    {
        /** @var array<string, array{K, U}> $newScalars */
        $newScalars = [];
        /** @var array<int, array{object, U}> $newObjects */
        $newObjects = [];

        foreach ($this->scalars as $hash => $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            $newScalars[$hash] = [$pair[0], $mapper($pair[0], $pair[1])];
        }

        foreach ($this->objects as $id => $pair) {
            /** @var K $key */
            $key = $pair[0];

            /** @psalm-suppress ImpureFunctionCall */
            $newObjects[$id] = [$pair[0], $mapper($key, $pair[1])];
        }

        return new self($newScalars, $newObjects);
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
        /** @var list<self<K, U>> $results */
        $results = [];

        foreach ($this->scalars as $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            $results[] = $mapper($pair[0], $pair[1]);
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];

            /** @psalm-suppress ImpureFunctionCall */
            $results[] = $mapper($key, $pair[1]);
        }

        /** @var array<string, array{K, U}> $newScalars */
        $newScalars = [];
        /** @var array<int, array{object, U}> $newObjects */
        $newObjects = [];

        foreach ($results as $result) {
            foreach ($result->scalars as $hash => $pair) {
                $newScalars[$hash] = $pair;
            }

            foreach ($result->objects as $id => $pair) {
                $newObjects[$id] = $pair;
            }
        }

        return new self($newScalars, $newObjects);
    }

    /** @param callable(K, V): void $callback */
    public function forEach(callable $callback): void
    {
        foreach ($this->scalars as $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($pair[0], $pair[1]);
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];

            /** @psalm-suppress ImpureFunctionCall */
            $callback($key, $pair[1]);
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

        foreach ($this->scalars as $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            $carry = $reducer($carry, $pair[0], $pair[1]);
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];

            /** @psalm-suppress ImpureFunctionCall */
            $carry = $reducer($carry, $key, $pair[1]);
        }

        return $carry;
    }

    /**
     * @param K $key
     * @return Option<V>
     */
    public function get(mixed $key): Option
    {
        if (\is_object($key)) {
            $id = \spl_object_id($key);

            if (isset($this->objects[$id])) {
                return Option::some($this->objects[$id][1]);
            }

            return Option::none();
        }

        $hash = KeyEncoder::encode($key);

        if (isset($this->scalars[$hash])) {
            return Option::some($this->scalars[$hash][1]);
        }

        return Option::none();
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
        if (\is_object($key)) {
            $newObjects = $this->objects;
            $newObjects[\spl_object_id($key)] = [$key, $value];

            return new self($this->scalars, $newObjects);
        }

        $newScalars = $this->scalars;
        $newScalars[KeyEncoder::encode($key)] = [$key, $value];

        return new self($newScalars, $this->objects);
    }

    /**
     * @param K $key
     * @return self<K, V>
     */
    public function remove(mixed $key): self
    {
        if (\is_object($key)) {
            $id = \spl_object_id($key);

            if (!isset($this->objects[$id])) {
                return $this;
            }

            $newObjects = $this->objects;
            unset($newObjects[$id]);

            return new self($this->scalars, $newObjects);
        }

        $hash = KeyEncoder::encode($key);

        if (!isset($this->scalars[$hash])) {
            return $this;
        }

        $newScalars = $this->scalars;
        unset($newScalars[$hash]);

        return new self($newScalars, $this->objects);
    }

    public function isEmpty(): bool
    {
        return \count($this->scalars) === 0 && \count($this->objects) === 0;
    }

    /** @return Set<K> */
    public function keys(): Set
    {
        /** @var array<K> $keys */
        $keys = [];

        foreach ($this->scalars as $pair) {
            $keys[] = $pair[0];
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];
            $keys[] = $key;
        }

        return Set::fromArray($keys);
    }

    /** @return Sequence<V> */
    public function values(): Sequence
    {
        $values = [];

        foreach ($this->scalars as $pair) {
            $values[] = $pair[1];
        }

        foreach ($this->objects as $pair) {
            $values[] = $pair[1];
        }

        return Sequence::fromArray($values);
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

        foreach ($this->scalars as $hash => $pair) {
            if (!$other->containsKey($pair[0])) {
                return false;
            }

            if ($other->get($pair[0])->unwrap() !== $pair[1]) {
                return false;
            }
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];

            if (!$other->containsKey($key)) {
                return false;
            }

            if ($other->get($key)->unwrap() !== $pair[1]) {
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
        foreach ($this->scalars as $pair) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($pair[0], $pair[1])) {
                return Option::some(Pair::of($pair[0], $pair[1]));
            }
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];
            $value = $pair[1];

            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($key, $value)) {
                return Option::some(Pair::of($key, $value));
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
        $newScalars = $this->scalars;

        foreach ($other->scalars as $hash => $pair) {
            $newScalars[$hash] = $pair;
        }

        $newObjects = $this->objects;

        foreach ($other->objects as $id => $pair) {
            $newObjects[$id] = $pair;
        }

        return new self($newScalars, $newObjects);
    }

    public function size(): int
    {
        return \count($this->scalars) + \count($this->objects);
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
        foreach ($this->scalars as $pair) {
            yield [$pair[0], $pair[1]];
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];
            yield [$key, $pair[1]];
        }
    }

    /** @return array<array{K, V}> */
    public function toArray(): array
    {
        /** @var array<array{K, V}> $result */
        $result = [];

        foreach ($this->scalars as $pair) {
            $result[] = [$pair[0], $pair[1]];
        }

        foreach ($this->objects as $pair) {
            /** @var K $key */
            $key = $pair[0];
            $result[] = [$key, $pair[1]];
        }

        return $result;
    }
}
