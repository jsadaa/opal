<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Option\Option;

/**
 * A collection of unique values.
 *
 * @template T
 * @psalm-immutable
 * @template-implements \IteratorAggregate<int, T>
 */
final readonly class Set implements \Countable, \IteratorAggregate
{
    /** @var Map<T, bool> */
    private Map $map;

    /**
     * @param Map<T, bool> $map
     */
    private function __construct(Map $map)
    {
        $this->map = $map;
    }

    /**
     * @return array<string, mixed>
     * @psalm-suppress ImpureMethodCall
     */
    public function __debugInfo(): array
    {
        $items = [];

        foreach ($this->map as $pair) {
            $items[] = $pair[0];
        }

        return ['Set' => $items];
    }

    /**
     * Creates a new set from the given values.
     *
     * @template U
     * @param U ...$values
     * @psalm-pure
     * @return Set<U>
     */
    public static function of(mixed ...$values): self
    {
        return new self(Map::ofKeys($values, true));
    }

    /**
     * Creates a new empty set.
     *
     * @template U
     * @return Set<U>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self(Map::new());
    }

    /**
     * Adds a value to the set.
     *
     * @param T $value
     * @return Set<T>
     */
    public function add(mixed $value): self
    {
        return new self($this->map->add($value, true));
    }

    /**
     * Clears the set.
     *
     * @return Set<T>
     */
    public function clear(): self
    {
        return new self(Map::new());
    }

    /**
     * Checks if the set contains a value.
     *
     * @param T $value
     */
    public function contains(mixed $value): bool
    {
        return $this->map->containsKey($value);
    }

    /**
     * Computes the difference between two sets.
     *
     * @param Set<T> $other
     * @return Set<T>
     */
    public function difference(self $other): self
    {
        return $this->filter(static fn($value) => !$other->contains($value));
    }

    /**
     * Computes the intersection of two sets.
     *
     * @param Set<T> $other
     * @return Set<T>
     */
    public function intersection(self $other): self
    {
        return $this->filter(static fn($value) => $other->contains($value));
    }

    /**
     * Checks if the set is disjoint with another set.
     *
     * @param Set<T> $other
     */
    public function isDisjoint(self $other): bool
    {
        return $this->intersection($other)->isEmpty();
    }

    /**
     * Checks if the set is empty.
     *
     */
    public function isEmpty(): bool
    {
        return $this->map->isEmpty();
    }

    /**
     * Checks if the set is equal to another set.
     *
     * @param Set<T> $other
     */
    public function eq(self $other): bool
    {
        if ($this->size() !== $other->size()) {
            return false;
        }

        // Check if all keys in this set exist in other set
        return $this->all(static fn($value) => $other->contains($value));
    }

    /**
     * Checks if the set is a subset of another set.
     *
     * @param Set<T> $other
     */
    public function isSubset(self $other): bool
    {
        return $this->all(static fn($value) => $other->contains($value));
    }

    /**
     * Checks if the set is a superset of another set.
     *
     * @param Set<T> $other
     */
    public function isSuperset(self $other): bool
    {
        return $other->isSubset($this);
    }

    /**
     * Returns the number of elements in the set.
     *
     */
    public function size(): int
    {
        return $this->map->size();
    }

    /**
     * Returns the number of elements (implements Countable).
     */
    #[\Override]
    public function count(): int
    {
        return $this->size();
    }

    /**
     * Returns an iterator over the elements (implements IteratorAggregate).
     *
     * @return \Generator<int, T>
     * @psalm-suppress ImpureMethodCall
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        foreach ($this->map as $pair) {
            yield $pair[0];
        }
    }

    /**
     * Removes an element from the set.
     *
     * @param T $value
     * @return self<T>
     */
    public function remove(mixed $value): self
    {
        return new self($this->map->remove($value));
    }

    /**
     * Append another set to this set.
     *
     * @param Set<T> $other
     * @return self<T>
     */
    public function append(self $other): self
    {
        return new self($this->map->append($other->map));
    }

    /**
     * Map each element of the set to a new value.
     *
     * @template U
     * @param callable(T): U $mapper
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        /** @var self<U> $empty */
        $empty = new self(Map::new());

        /** @psalm-suppress ImpureFunctionCall */
        return $this->fold(
            /** @param T $val */
            static fn(self $acc, mixed $val) => $acc->add($mapper($val)),
            $empty,
        );
    }

    /**
     * Map elements to iterables and then flatten the result into a single collection
     *
     * @template U
     * @param callable(T): iterable<U> $mapper
     * @return self<U>
     */
    public function flatMap(callable $mapper): self
    {
        /** @var self<U> $empty */
        $empty = new self(Map::new());

        /** @psalm-suppress ImpureFunctionCall */
        return $this->fold(
            /**
             * @param self<U> $acc
             * @param T $val
             * @return self<U>
             */
            static function(self $acc, mixed $val) use ($mapper): self {
                foreach ($mapper($val) as $item) {
                    $acc = $acc->add($item);
                }

                return $acc;
            },
            $empty,
        );
    }

    /**
     * Filter elements based on a predicate function.
     *
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function filter(callable $predicate): self
    {
        return new self($this->map->filter(
            /**
             * @param T $key
             */
            static fn(mixed $key, bool $_): bool => $predicate($key),
        ));
    }

    /**
     * Check if any element in the set satisfies the given predicate.
     *
     * @param callable(T): bool $predicate
     */
    public function any(callable $predicate): bool
    {
        return $this->map->find(
            /**
             * @param T $key
             */
            static fn(mixed $key, bool $_): bool => $predicate($key),
        )->isSome();
    }

    /**
     * Check if all elements in the set satisfy the given predicate.
     *
     * @param callable(T): bool $predicate
     */
    public function all(callable $predicate): bool
    {
        $foundMismatch = $this
            ->map
            ->find(
                /** @param T $key */
                static fn(mixed $key, bool $_): bool => !$predicate($key),
            )
            ->isSome();

        return !$foundMismatch;
    }

    /**
     * Map each element to an optional value and filter out the None values
     *
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return self<U>
     */
    public function filterMap(callable $mapper): self
    {
        /** @var self<U> $empty */
        $empty = new self(Map::new());

        /** @psalm-suppress ImpureFunctionCall */
        return $this->fold(
            /**
             * @param self<U> $acc
             * @param T $val
             * @return self<U>
             */
            static function(self $acc, mixed $val) use ($mapper): self {
                $opt = $mapper($val);

                return $opt->isSome() ? $acc->add($opt->unwrap()) : $acc;
            },
            $empty,
        );
    }

    /**
     * Fold the collection to a single value using the given reducer.
     *
     * @template U
     * @param callable(U, T): U $reducer
     * @param U $initial
     * @return U
     */
    public function fold(callable $reducer, mixed $initial): mixed
    {
        return $this->map->fold(
            /**
             * @param U $acc
             * @param T $key
             */
            static fn(mixed $acc, mixed $key, bool $_): mixed => $reducer($acc, $key),
            $initial,
        );
    }

    /**
     * Flattens a collection of collections into a single collection
     *
     * @return self<T>
     */
    public function flatten(): self
    {
        return $this->flatMap(
            /**
             * @param T $x
             * @return iterable<T>
             * @psalm-suppress MixedReturnTypeCoercion
             */
            static fn(mixed $x): mixed => $x,
        );
    }

    /**
     * Apply the given callback to each element of the collection
     *
     * @param callable(T): void $callback
     */
    public function forEach(callable $callback): void
    {
        $this->map->forEach(
            /**
             * @param T $key
             */
            static function(mixed $key, bool $_) use ($callback): void {
                $callback($key);
            },
        );
    }

    /**
     * Convert the collection to an array
     *
     * @return array<T>
     */
    public function toArray(): array
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->map->fold(
            /**
             * @param array<T> $acc
             * @param T $key
             * @return array<T>
             */
            static function(array $acc, mixed $key, bool $_): array {
                $acc[] = $key;

                return $acc;
            },
            [],
        );
    }

    /**
     * Converts the collection to a Sequence.
     *
     * @return Sequence<T> A new Sequence instance with the elements of the collection
     */
    public function toSequence(): Sequence
    {
        return Sequence::ofArray($this->toArray());
    }

    /**
     * Creates a new Set instance from an array.
     *
     * @template A
     * @param array<A> $array
     * @psalm-pure
     * @return Set<A> A new Set instance with the elements of the array
     */
    public static function ofArray(array $array): self
    {
        return new self(Map::ofKeys($array, true));
    }
}
