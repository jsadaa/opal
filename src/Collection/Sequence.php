<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Collection\Sequence\Exception\IndexOutOfBounds;
use Opal\Internal\KeyEncoder;
use Opal\Option\Option;
use Opal\Result\Result;

/**
 * Ordered list of elements of one type, checked by Psalm only.
 *
 * @psalm-immutable
 * @template T
 * @template-implements \IteratorAggregate<int, T>
 */
final readonly class Sequence implements \Countable, \IteratorAggregate
{
    /** @var array<int, T> */
    private array $collection;

    /** @param array<array-key, T> $collection */
    private function __construct(array $collection = [])
    {
        $this->collection = \array_values($collection);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Sequence' => $this->collection];
    }

    /** @param callable(T): bool $predicate */
    public function all(callable $predicate): bool
    {
        foreach ($this->collection as $value) {
            /** @psalm-suppress ImpureFunctionCall */
            if (!$predicate($value)) {
                return false;
            }
        }

        return true;
    }

    /** @param callable(T): bool $predicate */
    public function any(callable $predicate): bool
    {
        foreach ($this->collection as $value) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return self<U>
     */
    public function filterMap(callable $mapper): self
    {
        $result = [];

        foreach ($this->collection as $value) {
            /** @psalm-suppress ImpureFunctionCall */
            $mapped = $mapper($value);

            if ($mapped->isSome()) {
                $result[] = $mapped->unwrap();
            }
        }

        return new self($result);
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return Option<U>
     */
    public function findMap(callable $mapper): Option
    {
        foreach ($this->collection as $value) {
            /** @psalm-suppress ImpureFunctionCall */
            $mapped = $mapper($value);

            if ($mapped->isSome()) {
                return $mapped;
            }
        }

        return Option::none();
    }

    /**
     * Same elements in the same order, compared with ===.
     *
     * @param Sequence<T> $other
     */
    public function eq(self $other): bool
    {
        if ($this->size() !== $other->size()) {
            return false;
        }

        foreach ($this->collection as $key => $value) {
            if ($value !== $other->collection[$key]) {
                return false;
            }
        }

        return true;
    }

    public function size(): int
    {
        return \count($this->collection);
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
        foreach ($this->collection as $key => $value) {
            yield $key => $value;
        }
    }

    /**
     * Stops at the end of the shorter sequence.
     *
     * @template U
     * @param self<U> $other
     * @return self<Pair<T, U>>
     */
    public function zip(self $other): self
    {
        $zipped = [];
        $length = \min($this->size(), $other->size());

        for ($i = 0; $i < $length; $i++) {
            $zipped[] = Pair::of($this->collection[$i], $other->collection[$i]);
        }

        return new self($zipped);
    }

    /**
     * @template U
     * @param U ...$elements
     * @return self<U>
     * @psalm-pure
     */
    public static function of(mixed ...$elements): self
    {
        /** @var self<U> */
        return new self($elements);
    }

    /**
     * Drops the keys. Faster than of(...$elements) on large arrays.
     *
     * @template U
     * @param array<U> $elements
     * @return self<U>
     * @psalm-pure
     */
    public static function fromArray(array $elements): self
    {
        /** @var self<U> */
        return new self($elements);
    }

    /**
     * @param self<T> $other
     * @return self<T>
     */
    public function append(self $other): self
    {
        return new self(\array_merge($this->collection, $other->collection));
    }

    /**
     * @template U
     * @return self<U>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self();
    }

    /**
     * @template U
     * @return self<U>
     */
    public function clear(): self
    {
        return self::new();
    }

    public function isEmpty(): bool
    {
        return \count($this->collection) === 0;
    }

    /**
     * @param int<0, max> $index
     * @return Option<T>
     */
    public function get(int $index): Option
    {
        return isset($this->collection[$index])
            ? Option::some($this->collection[$index])
            : Option::none();
    }

    /**
     * @param callable(T): bool $predicate
     * @return Option<T>
     */
    public function find(callable $predicate): Option
    {
        foreach ($this->collection as $item) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($item)) {
                return Option::some($item);
            }
        }

        return Option::none();
    }

    /**
     * Index of the first element === $element.
     *
     * @return Option<int>
     */
    public function indexOf(mixed $element): Option
    {
        $index = \array_search($element, $this->collection, true);

        return $index !== false ? Option::some($index) : Option::none();
    }

    /**
     * Compares with ===.
     *
     * @param T $element
     */
    public function contains(mixed $element): bool
    {
        return \in_array($element, $this->collection, true);
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function filter(callable $predicate): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return new self(\array_values(\array_filter($this->collection, $predicate)));
    }

    /**
     * @template U
     * @param callable(U, T): U $reducer
     * @param U $initial
     * @return U
     */
    public function fold(callable $reducer, mixed $initial): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \array_reduce($this->collection, $reducer, $initial);
    }

    /**
     * Overlapping windows; empty if the sequence holds fewer than $size elements.
     *
     * @param int<1, max> $size
     * @return self<Sequence<T>>
     */
    public function windows(int $size): self
    {
        $windows = [];
        $count = $this->size();

        if ($count < $size) {
            return self::new();
        }

        for ($i = 0; $i <= $count - $size; $i++) {
            $window = \array_slice($this->collection, $i, $size);
            $windows[] = self::of(...$window);
        }

        return self::of(...$windows);
    }

    /**
     * @template U
     * @param callable(T): iterable<U> $mapper
     * @return self<U>
     */
    public function flatMap(callable $mapper): self
    {
        return $this->map($mapper)->flatten();
    }

    /**
     * Flattens one level of nesting.
     *
     * @template U
     * @return self<U>
     */
    public function flatten(): self
    {
        /** @var array<int, U> $flattened */
        $flattened = [];

        foreach ($this->collection as $item) {
            if ($item instanceof self) {
                /** @var array<int, U> $array */
                $array = $item->toArray();

                foreach ($array as $subItem) {
                    $flattened[] = $subItem;
                }
            }
            elseif (\is_iterable($item)) {
                /**
                 * @var iterable<U> $item
                 * @psalm-suppress ImpureMethodCall
                 */
                foreach ($item as $subItem) {
                    $flattened[] = $subItem;
                }
            }
            else {
                /** @var U $item */
                $flattened[] = $item;
            }
        }

        return self::of(...$flattened);
    }

    /** @return array<int, T> */
    public function toArray(): array
    {
        return $this->collection;
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        /** @psalm-suppress ImpureFunctionCall */
        return new self(\array_map($mapper, $this->collection));
    }

    /** @param callable(T): void $callback */
    public function forEach(callable $callback): void
    {
        foreach ($this->collection as $item) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($item);
        }
    }

    /**
     * Returns the sequence unchanged if $index is outside [0, size()].
     *
     * @param int<0, max> $index
     * @param T $item
     * @return self<T>
     */
    public function insertAt(int $index, mixed $item): self
    {
        /** @psalm-suppress DocblockTypeContradiction Runtime guard for negative indexes */
        if ($index < 0 || $index > $this->size()) {
            return new self($this->collection);
        }

        $newCollection = $this->collection;
        \array_splice($newCollection, $index, 0, [$item]);

        return new self($newCollection);
    }

    /**
     * @param T $item
     * @return self<T>
     */
    public function add(mixed $item): self
    {
        $newCollection = $this->collection;
        $newCollection[] = $item;

        return new self($newCollection);
    }

    /**
     * Returns the sequence unchanged if $index is out of bounds.
     *
     * @param int<0, max> $index
     * @return self<T>
     */
    public function removeAt(int $index): self
    {
        /** @psalm-suppress DocblockTypeContradiction Runtime guard for negative indexes */
        if ($index < 0 || $index >= $this->size()) {
            return new self($this->collection);
        }

        $newCollection = $this->collection;
        \array_splice($newCollection, $index, 1);

        return new self($newCollection);
    }

    /** @return Option<T> */
    public function first(): Option
    {
        if ($this->isEmpty()) {
            return Option::none();
        }

        return Option::some($this->collection[0]);
    }

    /** @return Option<T> */
    public function last(): Option
    {
        if ($this->isEmpty()) {
            return Option::none();
        }

        return Option::some($this->collection[\count($this->collection) - 1]);
    }

    /**
     * Keeps the first occurrence. Scalars compare by type and value (1, '1' and true differ),
     * arrays by value, objects by identity.
     *
     * @return self<T>
     */
    public function unique(): self
    {
        if ($this->isEmpty()) {
            return new self();
        }

        $uniqueElements = [];
        $seen = [];

        foreach ($this->collection as $item) {
            $key = KeyEncoder::encode($item);

            if (!isset($seen[$key])) {
                $uniqueElements[] = $item;
                $seen[$key] = true;
            }
        }

        return new self($uniqueElements);
    }

    /**
     * The last chunk may be shorter.
     *
     * @param int<1, max> $size
     * @return self<self<T>>
     */
    public function chunk(int $size): self
    {
        $chunks = [];

        foreach (\array_chunk($this->collection, $size) as $chunk) {
            $chunks[] = new self($chunk);
        }

        return new self($chunks);
    }

    /**
     * first() holds the matching elements, second() the others.
     *
     * @param callable(T): bool $predicate
     * @return Pair<self<T>, self<T>>
     */
    public function partition(callable $predicate): Pair
    {
        $matching = [];
        $notMatching = [];

        foreach ($this->collection as $item) {
            /** @psalm-suppress ImpureFunctionCall */
            if ($predicate($item)) {
                $matching[] = $item;
            } else {
                $notMatching[] = $item;
            }
        }

        return Pair::of(new self($matching), new self($notMatching));
    }

    /**
     * Truncates to $size, or pads with $value.
     *
     * @param int<1, max> $size
     * @param T $value
     * @return self<T>
     */
    public function resize(int $size, mixed $value): self
    {
        if ($this->isEmpty()) {
            return new self(\array_fill(0, $size, $value));
        }

        if ($size < $this->size()) {
            return new self(\array_slice($this->collection, 0, $size));
        }

        $newCollection = \array_merge(
            $this->collection,
            \array_fill(0, $size - $this->size(), $value),
        );

        return new self($newCollection);
    }

    /**
     * @param int<0, max> $size
     * @return self<T>
     */
    public function truncate(int $size): self
    {
        if ($size <= 0) {
            return new self([]);
        }

        return new self(\array_slice($this->collection, 0, $size));
    }

    /** @return self<T> */
    public function reverse(): self
    {
        return new self(\array_reverse($this->collection));
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function takeWhile(callable $predicate): self
    {
        $index = 0;

        foreach ($this->collection as $item) {
            /** @psalm-suppress ImpureFunctionCall */
            if (!$predicate($item)) {
                break;
            }
            $index++;
        }

        return new self(\array_slice($this->collection, 0, $index));
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function skipWhile(callable $predicate): self
    {
        $index = 0;

        foreach ($this->collection as $item) {
            /** @psalm-suppress ImpureFunctionCall */
            if (!$predicate($item)) {
                break;
            }
            $index++;
        }

        return new self(\array_slice($this->collection, $index));
    }

    /**
     * @param int<0, max> $count
     * @return self<T>
     */
    public function take(int $count): self
    {
        $count = \max($count, 0);

        return new self(\array_slice($this->collection, 0, $count));
    }

    /**
     * @param int<0, max> $count
     * @return self<T>
     */
    public function skip(int $count): self
    {
        $count = \max($count, 0);

        return new self(\array_slice($this->collection, $count));
    }

    /**
     * @param int<0, max> $index1
     * @param int<0, max> $index2
     * @return Result<self<T>, IndexOutOfBounds>
     */
    public function swap(int $index1, int $index2): Result
    {
        /** @psalm-suppress DocblockTypeContradiction Runtime guard for negative indexes */
        if ($index1 < 0 || $index1 >= $this->size()) {
            return Result::err(new IndexOutOfBounds($index1, $this->size()));
        }

        /** @psalm-suppress DocblockTypeContradiction Runtime guard for negative indexes */
        if ($index2 < 0 || $index2 >= $this->size()) {
            return Result::err(new IndexOutOfBounds($index2, $this->size()));
        }

        $collection = $this->collection;
        $temp = $collection[$index1];
        $collection[$index1] = $collection[$index2];
        $collection[$index2] = $temp;

        return Result::ok(new self($collection));
    }

    /**
     * @param callable(T, T): int $comparator
     * @return self<T>
     */
    public function sortBy(callable $comparator): self
    {
        $sorted = $this->collection;

        /** @psalm-suppress ImpureFunctionCall */
        \usort($sorted, $comparator);

        return new self($sorted);
    }

    /**
     * Numeric order for int and float, string order for strings, PHP order otherwise.
     * The type of the first element decides.
     *
     * @return self<T>
     */
    public function sort(): self
    {
        if ($this->isEmpty()) {
            return new self([]);
        }

        $sorted = $this->collection;
        // int stays on SORT_REGULAR: SORT_NUMERIC compares as float and misorders ints above 2^53.
        $sortType = match (\get_debug_type($sorted[0])) {
            'float' => \SORT_NUMERIC,
            'string' => \SORT_STRING,
            default => \SORT_REGULAR,
        };

        \sort($sorted, $sortType);

        return new self($sorted);
    }

    /** @return Set<T> */
    public function toSet(): Set
    {
        return Set::fromArray($this->collection);
    }
}
