<?php

declare(strict_types = 1);

namespace Opal\Collection;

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

    /** @return Sequence<T> */
    public function collect(): Sequence
    {
        /** @psalm-suppress ImpureFunctionCall */
        return Sequence::fromArray(\iterator_to_array(($this->source)(), false));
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
