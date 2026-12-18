<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Option\Option;

/**
 * Collection of unique values, compared like Map keys. Iterates in insertion order.
 *
 * @template T
 * @psalm-immutable
 * @template-implements \IteratorAggregate<int, T>
 */
final readonly class Set implements \Countable, \IteratorAggregate
{
    /** @var Map<T, bool> */
    private Map $map;

    /** @param Map<T, bool> $map */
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
     * @template U
     * @param U ...$values
     * @psalm-pure
     * @return Set<U>
     */
    public static function of(mixed ...$values): self
    {
        return new self(Map::fromKeys($values, true));
    }

    /**
     * @template U
     * @return Set<U>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self(Map::new());
    }

    /**
     * @param T $value
     * @return Set<T>
     */
    public function add(mixed $value): self
    {
        return new self($this->map->add($value, true));
    }

    /** @return Set<T> */
    public function clear(): self
    {
        return new self(Map::new());
    }

    /** @param T $value */
    public function contains(mixed $value): bool
    {
        return $this->map->containsKey($value);
    }

    /**
     * Elements not in $other.
     *
     * @param Set<T> $other
     * @return Set<T>
     */
    public function difference(self $other): self
    {
        return $this->filter(static fn($value) => !$other->contains($value));
    }

    /**
     * @param Set<T> $other
     * @return Set<T>
     */
    public function intersection(self $other): self
    {
        return $this->filter(static fn($value) => $other->contains($value));
    }

    /** @param Set<T> $other */
    public function isDisjoint(self $other): bool
    {
        return $this->intersection($other)->isEmpty();
    }

    public function isEmpty(): bool
    {
        return $this->map->isEmpty();
    }

    /** @param Set<T> $other */
    public function eq(self $other): bool
    {
        return $this->size() === $other->size() && $this->all(static fn($value) => $other->contains($value));
    }

    /** @param Set<T> $other */
    public function isSubset(self $other): bool
    {
        return $this->all(static fn($value) => $other->contains($value));
    }

    /** @param Set<T> $other */
    public function isSuperset(self $other): bool
    {
        return $other->isSubset($this);
    }

    public function size(): int
    {
        return $this->map->size();
    }

    #[\Override]
    public function count(): int
    {
        return $this->size();
    }

    /**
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
     * @param T $value
     * @return self<T>
     */
    public function remove(mixed $value): self
    {
        return new self($this->map->remove($value));
    }

    /**
     * @param Set<T> $other
     * @return self<T>
     */
    public function append(self $other): self
    {
        return new self($this->map->append($other->map));
    }

    /**
     * Values mapped to the same result merge.
     *
     * @template U
     * @param callable(T): U $mapper
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return self::fromArray(\array_map($mapper, $this->toArray()));
    }

    /**
     * @template U
     * @param callable(T): iterable<U> $mapper
     * @return self<U>
     */
    public function flatMap(callable $mapper): self
    {
        $values = [];

        foreach ($this->toArray() as $value) {
            /**
             * @psalm-suppress ImpureFunctionCall
             * @psalm-suppress ImpureMethodCall
             */
            foreach ($mapper($value) as $item) {
                $values[] = $item;
            }
        }

        return self::fromArray($values);
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function filter(callable $predicate): self
    {
        return new self($this->map->filter(
            /** @param T $key */
            static fn(mixed $key, bool $_): bool => $predicate($key),
        ));
    }

    /** @param callable(T): bool $predicate */
    public function any(callable $predicate): bool
    {
        return $this
            ->map
            ->find(
                /** @param T $key */
                static fn(mixed $key, bool $_): bool => $predicate($key),
            )
            ->isSome();
    }

    /** @param callable(T): bool $predicate */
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
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return self<U>
     */
    public function filterMap(callable $mapper): self
    {
        $values = [];

        foreach ($this->toArray() as $value) {
            /** @psalm-suppress ImpureFunctionCall */
            $option = $mapper($value);

            if ($option->isSome()) {
                $values[] = $option->unwrap();
            }
        }

        return self::fromArray($values);
    }

    /**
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
     * Flattens one level of nesting.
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

    /** @param callable(T): void $callback */
    public function forEach(callable $callback): void
    {
        $this->map->forEach(
            /** @param T $key */
            static function(mixed $key, bool $_) use ($callback): void {
                $callback($key);
            },
        );
    }

    /**
     * @return list<T>
     * @psalm-suppress ImpureMethodCall
     */
    public function toArray(): array
    {
        $values = [];

        foreach ($this->map as [$value]) {
            $values[] = $value;
        }

        return $values;
    }

    /** @return Sequence<T> */
    public function toSequence(): Sequence
    {
        return Sequence::fromArray($this->toArray());
    }

    /** @return Iter<T> */
    public function toIter(): Iter
    {
        return Iter::fromGenerator($this->getIterator(...));
    }

    /**
     * @template A
     * @param array<A> $array
     * @psalm-pure
     * @return Set<A>
     */
    public static function fromArray(array $array): self
    {
        return new self(Map::fromKeys($array, true));
    }
}
