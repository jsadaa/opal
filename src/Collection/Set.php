<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Option\Option;

/**
 * Collection of unique values, compared like Map keys.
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
        return new self(Map::ofKeys($values, true));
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
        if ($this->size() !== $other->size()) {
            return false;
        }

        return $this->all(static fn($value) => $other->contains($value));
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

    /** @param callable(T): bool $predicate */
    public function any(callable $predicate): bool
    {
        return $this->map->find(
            /**
             * @param T $key
             */
            static fn(mixed $key, bool $_): bool => $predicate($key),
        )->isSome();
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

    /** @return array<T> */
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

    /** @return Sequence<T> */
    public function toSequence(): Sequence
    {
        return Sequence::ofArray($this->toArray());
    }

    /**
     * @template A
     * @param array<A> $array
     * @psalm-pure
     * @return Set<A>
     */
    public static function ofArray(array $array): self
    {
        return new self(Map::ofKeys($array, true));
    }
}
