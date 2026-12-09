<?php

declare(strict_types = 1);

namespace Opal\Option;

use Opal\Option\Exception\UnwrapError;
use Opal\Result\Result;

/**
 * Some(value) or None.
 *
 * @template T
 * @psalm-immutable
 */
final readonly class Option
{
    /** @var Some<T>|None */
    private Some | None $value;

    /** @param Some<T>|None $value */
    private function __construct(Some | None $value)
    {
        $this->value = $value;
    }

    /**
     * @return array<string, mixed>
     * @psalm-suppress ImpureMethodCall
     */
    public function __debugInfo(): array
    {
        if ($this->value instanceof Some) {
            return ['Some' => $this->value->unwrap()];
        }

        return ['None' => null];
    }

    /**
     * @template U
     * @param callable(T): U $some
     * @param callable(): U $none
     * @return U
     */
    public function match(callable $some, callable $none): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some ? $some($this->value->unwrap()) : $none();
    }

    public function isSome(): bool
    {
        return $this->value instanceof Some;
    }

    /** @param callable(T): bool $predicate */
    public function isSomeAnd(callable $predicate): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some && $predicate($this->value->unwrap());
    }

    /**
     * @throws UnwrapError
     * @return T
     */
    public function unwrap(): mixed
    {
        return $this->value instanceof Some
            ? $this->value->unwrap()
            : throw new UnwrapError('Cannot call unwrap() on None');
    }

    public function isNone(): bool
    {
        return $this->value instanceof None;
    }

    /** @param callable(T): bool $predicate */
    public function isNoneOr(callable $predicate): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return !$this->value instanceof Some || $predicate($this->value->unwrap());
    }

    /**
     * @param T $default
     * @return T
     */
    public function unwrapOr(mixed $default): mixed
    {
        return $this->value instanceof Some ? $this->value->unwrap() : $default;
    }

    /**
     * @param callable(): T $default
     * @return T
     */
    public function unwrapOrElse(callable $default): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some ? $this->value->unwrap() : $default();
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @return Option<U>
     */
    public function map(callable $mapper): self
    {
        if ($this->value instanceof None) {
            /** @var Option<U> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return self::some($mapper($this->value->unwrap()));
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param U $default
     * @return U
     */
    public function mapOr(callable $mapper, mixed $default): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some ? $mapper($this->value->unwrap()) : $default;
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param callable(): U $default
     * @return U
     */
    public function mapOrElse(callable $mapper, callable $default): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some ? $mapper($this->value->unwrap()) : $default();
    }

    /**
     * @template U
     * @return self<U>
     * @psalm-pure
     */
    public static function none(): self
    {
        return new self(None::new());
    }

    /**
     * @template U
     * @param U $value
     * @return self<U>
     * @psalm-pure
     */
    public static function some(mixed $value): self
    {
        return new self(Some::from($value));
    }

    /**
     * None if $value is null.
     *
     * @template U
     * @param U|null $value
     * @return self<U>
     * @psalm-pure
     */
    public static function from(mixed $value): self
    {
        /** @var self<U> */
        return $value !== null ? self::some($value) : self::none();
    }

    /**
     * @param callable(T): bool $predicate
     * @return Option<T>
     */
    public function filter(callable $predicate): self
    {
        return $this->isSomeAnd($predicate) ? $this : self::none();
    }

    /**
     * Flattens one level of nesting.
     *
     * @return Option<T>
     */
    public function flatten(): self
    {
        $inner = $this->value instanceof Some ? $this->value->unwrap() : null;

        /** @var Option<T> */
        return $inner instanceof self ? $inner : $this;
    }

    /**
     * @template E
     *
     * @param E $err
     * @return Result<T, E>
     */
    public function toResult(mixed $err): Result
    {
        return $this->value instanceof Some ? Result::ok($this->value->unwrap()) : Result::err($err);
    }

    /**
     * @template E
     *
     * @param callable(): E $err
     * @return Result<T, E>
     */
    public function toResultOrElse(callable $err): Result
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Some ? Result::ok($this->value->unwrap()) : Result::err($err());
    }

    /**
     * @param Option<T> $other
     * @return Option<T>
     */
    public function or(self $other): self
    {
        return $this->isNone() ? $other : $this;
    }

    /**
     * @param callable(): Option<T> $fallback
     * @return Option<T>
     */
    public function orElse(callable $fallback): self
    {
        if ($this->isNone()) {
            /** @psalm-suppress ImpureFunctionCall */
            return $fallback();
        }

        return $this;
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return Option<U>
     */
    public function flatMap(callable $mapper): self
    {
        if ($this->value instanceof None) {
            /** @var Option<U> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($this->value->unwrap());
    }

    /**
     * @param callable(T): void $callback
     * @return Option<T>
     */
    public function inspect(callable $callback): self
    {
        if ($this->value instanceof Some) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($this->value->unwrap());
        }

        return $this;
    }
}
