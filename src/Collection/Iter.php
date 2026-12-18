<?php

declare(strict_types = 1);

namespace Opal\Collection;

use Opal\Option\Option;
use Opal\Result\Result;

/**
 * Lazy sequence of elements of one type, checked by Psalm only. Each terminal operation runs it again from its source.
 *
 * @psalm-immutable
 * @template-covariant T
 * @template-implements \IteratorAggregate<int, T>
 */
final readonly class Iter implements \IteratorAggregate
{
    /** @var \Closure(): iterable<T> */
    private \Closure $source;

    /** @param \Closure(): iterable<T> $source */
    private function __construct(\Closure $source)
    {
        $this->source = $source;
    }

    /**
     * @template U
     * @return self<U>
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self(static fn(): array => []);
    }

    /**
     * @template U
     * @param U ...$elements
     * @return self<U>
     * @psalm-pure
     */
    public static function of(mixed ...$elements): self
    {
        return new self(static fn(): array => $elements);
    }

    /**
     * Drops the keys.
     *
     * @template U
     * @param array<U> $elements
     * @return self<U>
     * @psalm-pure
     */
    public static function fromArray(array $elements): self
    {
        return new self(static fn(): array => $elements);
    }

    /**
     * Calls $factory at each run.
     *
     * @template U
     * @param callable(): iterable<U> $factory
     * @return self<U>
     * @psalm-pure
     */
    public static function fromGenerator(callable $factory): self
    {
        return new self(static fn(): iterable => $factory());
    }

    /**
     * From $start up to $end, excluded; empty if $start >= $end.
     *
     * @param int<1, max> $step
     * @return self<int>
     * @psalm-pure
     */
    public static function range(int $start, int $end, int $step = 1): self
    {
        return new self(static function() use ($start, $end, $step): \Generator {
            $value = $start;

            // Past PHP_INT_MAX, $value becomes a float of at least 2^63, never below an int: the loop ends.
            while ($value < $end) {
                yield $value;

                $value += $step;
            }
        });
    }

    /**
     * Infinite: bound it with take() or takeWhile().
     *
     * @template U
     * @param U $value
     * @return self<U>
     * @psalm-pure
     */
    public static function repeat(mixed $value): self
    {
        return new self(static function() use ($value): \Generator {
            while (true) {
                yield $value;
            }
        });
    }

    /**
     * $first, then $next of each element, until $next returns None.
     *
     * @template U
     * @param callable(U): Option<U> $next
     * @param U $first
     * @return self<U>
     * @psalm-pure
     */
    public static function successors(callable $next, mixed $first): self
    {
        return new self(static function() use ($next, $first): \Generator {
            $current = Option::some($first);

            while ($current->isSome()) {
                $value = $current->unwrap();

                yield $value;

                $current = $next($value);
            }
        });
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        return new self(function() use ($mapper): \Generator {
            foreach (($this->source)() as $value) {
                yield $mapper($value);
            }
        });
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function filter(callable $predicate): self
    {
        return new self(function() use ($predicate): \Generator {
            foreach (($this->source)() as $value) {
                if ($predicate($value)) {
                    yield $value;
                }
            }
        });
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return self<U>
     */
    public function filterMap(callable $mapper): self
    {
        return new self(function() use ($mapper): \Generator {
            foreach (($this->source)() as $value) {
                $mapped = $mapper($value);

                if ($mapped->isSome()) {
                    yield $mapped->unwrap();
                }
            }
        });
    }

    /**
     * @template U
     * @param callable(T): iterable<U> $mapper
     * @return self<U>
     */
    public function flatMap(callable $mapper): self
    {
        return new self(function() use ($mapper): \Generator {
            foreach (($this->source)() as $value) {
                yield from $mapper($value);
            }
        });
    }

    /**
     * Flattens one level of nesting.
     *
     * @template U
     * @psalm-if-this-is Iter<iterable<U>>
     * @return self<U>
     */
    public function flatten(): self
    {
        return new self(function(): \Generator {
            /** @var iterable<U> $inner */
            foreach (($this->source)() as $inner) {
                yield from $inner;
            }
        });
    }

    /**
     * Calls $callback as each element goes through, at each run.
     *
     * @param callable(T): void $callback
     * @return self<T>
     */
    public function inspect(callable $callback): self
    {
        return new self(function() use ($callback): \Generator {
            foreach (($this->source)() as $value) {
                $callback($value);

                yield $value;
            }
        });
    }

    /**
     * Pulls at most $count elements from the source.
     *
     * @param int<0, max> $count
     * @return self<T>
     */
    public function take(int $count): self
    {
        return new self(function() use ($count): \Generator {
            if ($count === 0) {
                return;
            }

            $taken = 0;

            foreach (($this->source)() as $value) {
                yield $value;

                $taken++;

                if ($taken === $count) {
                    return;
                }
            }
        });
    }

    /**
     * @param int<0, max> $count
     * @return self<T>
     */
    public function skip(int $count): self
    {
        return new self(function() use ($count): \Generator {
            $skipped = 0;

            foreach (($this->source)() as $value) {
                if ($skipped < $count) {
                    $skipped++;

                    continue;
                }

                yield $value;
            }
        });
    }

    /**
     * Stops pulling from the source at the first element that fails $predicate.
     *
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function takeWhile(callable $predicate): self
    {
        return new self(function() use ($predicate): \Generator {
            foreach (($this->source)() as $value) {
                if (!$predicate($value)) {
                    return;
                }

                yield $value;
            }
        });
    }

    /**
     * @param callable(T): bool $predicate
     * @return self<T>
     */
    public function skipWhile(callable $predicate): self
    {
        return new self(function() use ($predicate): \Generator {
            $skipping = true;

            foreach (($this->source)() as $value) {
                if ($skipping && $predicate($value)) {
                    continue;
                }

                $skipping = false;

                yield $value;
            }
        });
    }

    /**
     * The last chunk may be shorter.
     *
     * @param int<1, max> $size
     * @return self<Sequence<T>>
     */
    public function chunk(int $size): self
    {
        return new self(function() use ($size): \Generator {
            $chunk = [];

            foreach (($this->source)() as $value) {
                $chunk[] = $value;

                if (\count($chunk) === $size) {
                    yield Sequence::fromArray($chunk);

                    $chunk = [];
                }
            }

            if ($chunk !== []) {
                yield Sequence::fromArray($chunk);
            }
        });
    }

    /**
     * Stops at the end of the shorter one.
     *
     * @template U
     * @param self<U> $other
     * @return self<Pair<T, U>>
     */
    public function zip(self $other): self
    {
        /** @var self<Pair<T, U>> */
        return new self(function() use ($other): \Generator {
            $left = $this->getIterator();
            $right = $other->getIterator();

            while ($left->valid() && $right->valid()) {
                yield Pair::of($left->current(), $right->current());

                $left->next();
                $right->next();
            }
        });
    }

    /**
     * @param self<T> $other
     * @return self<T>
     */
    public function append(self $other): self
    {
        return new self(function() use ($other): \Generator {
            yield from ($this->source)();
            yield from ($other->source)();
        });
    }

    /** @return Sequence<T> */
    public function collect(): Sequence
    {
        /** @psalm-suppress ImpureFunctionCall */
        return Sequence::fromArray(\iterator_to_array(($this->source)(), false));
    }

    /** @return Set<T> */
    public function collectSet(): Set
    {
        /** @psalm-suppress ImpureFunctionCall */
        return Set::fromArray(\iterator_to_array(($this->source)(), false));
    }

    /**
     * A later pair replaces an earlier one with the same key.
     *
     * @template K
     * @template V
     * @psalm-if-this-is Iter<Pair<K, V>>
     * @return Map<K, V>
     */
    public function collectMap(): Map
    {
        /**
         * @var list<Pair<K, V>> $pairs
         * @psalm-suppress ImpureFunctionCall
         */
        $pairs = \iterator_to_array(($this->source)(), false);

        return Map::fromPairs(...$pairs);
    }

    /**
     * Stops pulling from the source at the first Err.
     *
     * @template U
     * @template E
     * @psalm-if-this-is Iter<Result<U, E>>
     * @return Result<Sequence<U>, E>
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function tryCollect(): Result
    {
        $values = [];

        foreach (($this->source)() as $result) {
            /** @var Result<U, E> $result */
            if ($result->isErr()) {
                return Result::err($result->unwrapErr());
            }

            $values[] = $result->unwrap();
        }

        return Result::ok(Sequence::fromArray($values));
    }

    /**
     * @template U
     * @param callable(U, T): U $reducer
     * @param U $initial
     * @return U
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function fold(callable $reducer, mixed $initial): mixed
    {
        $carry = $initial;

        foreach (($this->source)() as $value) {
            $carry = $reducer($carry, $value);
        }

        return $carry;
    }

    /**
     * @param callable(T): void $callback
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function forEach(callable $callback): void
    {
        foreach (($this->source)() as $value) {
            $callback($value);
        }
    }

    /**
     * @param callable(T): bool $predicate
     * @return Option<T>
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function find(callable $predicate): Option
    {
        foreach (($this->source)() as $value) {
            if ($predicate($value)) {
                return Option::some($value);
            }
        }

        return Option::none();
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return Option<U>
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function findMap(callable $mapper): Option
    {
        foreach (($this->source)() as $value) {
            $mapped = $mapper($value);

            if ($mapped->isSome()) {
                return $mapped;
            }
        }

        return Option::none();
    }

    /**
     * @param callable(T): bool $predicate
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function any(callable $predicate): bool
    {
        foreach (($this->source)() as $value) {
            if ($predicate($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(T): bool $predicate
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function all(callable $predicate): bool
    {
        foreach (($this->source)() as $value) {
            if (!$predicate($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return Option<T>
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function first(): Option
    {
        foreach (($this->source)() as $value) {
            return Option::some($value);
        }

        return Option::none();
    }

    /**
     * Runs the whole Iter: never returns on an infinite one.
     *
     * @return Option<T>
     * @psalm-suppress ImpureFunctionCall, ImpureMethodCall
     */
    public function last(): Option
    {
        $found = false;
        $last = null;

        foreach (($this->source)() as $value) {
            $found = true;
            $last = $value;
        }

        /** @var Option<T> */
        return $found ? Option::some($last) : Option::none();
    }

    /**
     * Runs the whole Iter: never returns on an infinite one.
     *
     * @psalm-suppress ImpureFunctionCall
     */
    public function count(): int
    {
        return \iterator_count(($this->source)());
    }

    /**
     * @return \Generator<int, T>
     * @psalm-suppress ImpureMethodCall
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        /** @psalm-suppress ImpureFunctionCall */
        foreach (($this->source)() as $value) {
            yield $value;
        }
    }
}
