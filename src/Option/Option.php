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
    /**
     * @var Some<T>|None
     */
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
        if ($this->isSome()) {
            /** @var Some<T> $value */
            $value = $this->value;

            /** @psalm-suppress ImpureFunctionCall */
            return $some($value->unwrap());
        }

        /** @psalm-suppress ImpureFunctionCall */
        return $none();
    }

    public function isSome(): bool
    {
        return $this->value instanceof Some;
    }

    /** @param callable(T): bool $predicate */
    public function isSomeAnd(callable $predicate): bool
    {
        if ($this->isSome()) {
            /** @var Some<T> $value */
            $value = $this->value;

            /** @psalm-suppress ImpureFunctionCall */
            return $predicate($value->unwrap());
        }

        return false;
    }

    /**
     * @throws UnwrapError
     * @return T
     */
    public function unwrap(): mixed
    {
        if ($this->isNone()) {
            throw new UnwrapError('Cannot call unwrap() on None');
        }

        /** @var Some<T> $value */
        $value = $this->value;

        return $value->unwrap();
    }

    public function isNone(): bool
    {
        return $this->value instanceof None;
    }

    /** @param callable(T): bool $predicate */
    public function isNoneOr(callable $predicate): bool
    {
        if ($this->isNone()) {
            return true;
        }

        /** @var Some<T> $value */
        $value = $this->value;

        /** @psalm-suppress ImpureFunctionCall */
        return $predicate($value->unwrap());
    }

    /**
     * @param T $default
     * @return T
     */
    public function unwrapOr(mixed $default): mixed
    {
        if ($this->isNone()) {
            return $default;
        }

        /** @var Some<T> $value */
        $value = $this->value;

        return $value->unwrap();
    }

    /**
     * @param callable(): T $default
     * @return T
     */
    public function unwrapOrElse(callable $default): mixed
    {
        if ($this->isNone()) {
            /** @psalm-suppress ImpureFunctionCall */
            return $default();
        }

        /** @var Some<T> $value */
        $value = $this->value;

        return $value->unwrap();
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @return Option<U>
     */
    public function map(callable $mapper): self
    {
        if ($this->isNone()) {
            return self::none();
        }

        /** @var Some<T> $value */
        $value = $this->value;

        /** @psalm-suppress ImpureFunctionCall */
        return self::some($mapper($value->unwrap()));
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param U $default
     * @return U
     */
    public function mapOr(callable $mapper, mixed $default): mixed
    {
        if ($this->isNone()) {
            return $default;
        }

        /** @var Some<T> $value */
        $value = $this->value;

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($value->unwrap());
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param callable(): U $default
     * @return U
     */
    public function mapOrElse(callable $mapper, callable $default): mixed
    {
        if ($this->isNone()) {
            /** @psalm-suppress ImpureFunctionCall */
            return $default();
        }

        /** @var Some<T> $value */
        $value = $this->value;

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($value->unwrap());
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
        return new self(Some::of($value));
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
        if ($this->isNone()) {
            return self::none();
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        /** @psalm-suppress ImpureFunctionCall */
        return $predicate($unwrapped) ? self::some($unwrapped) : self::none();
    }

    /**
     * Flattens one level of nesting.
     *
     * @return Option<T>
     */
    public function flatten(): self
    {
        if ($this->isNone()) {
            return self::none();
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        return $unwrapped instanceof self ? $unwrapped : self::some($unwrapped);
    }

    /**
     * @template E
     *
     * @param E $err
     * @return Result<T, E>
     */
    public function toResult(mixed $err): Result
    {
        if ($this->isNone()) {
            return Result::err($err);
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        return Result::ok($unwrapped);
    }

    /**
     * @template E
     *
     * @param callable(): E $err
     * @return Result<T, E>
     */
    public function toResultOrElse(callable $err): Result
    {
        if ($this->isNone()) {
            /** @psalm-suppress ImpureFunctionCall */
            return Result::err($err());
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        return Result::ok($unwrapped);
    }

    /**
     * @param Option<T> $other
     * @return Option<T>
     */
    public function or(self $other): self
    {
        if ($this->isNone()) {
            return $other;
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        return self::some($unwrapped);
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

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        return self::some($unwrapped);
    }

    /**
     * @template U
     * @param callable(T): Option<U> $mapper
     * @return Option<U>
     */
    public function flatMap(callable $mapper): self
    {
        if ($this->isNone()) {
            return self::none();
        }

        /** @var Some<T> $value */
        $value = $this->value;
        $unwrapped = $value->unwrap();

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($unwrapped);
    }

    /**
     * @param callable(T): void $callback
     * @return Option<T>
     */
    public function inspect(callable $callback): self
    {
        if ($this->isSome()) {
            /** @var Some<T> $value */
            $value = $this->value;
            $unwrapped = $value->unwrap();

            /** @psalm-suppress ImpureFunctionCall */
            $callback($unwrapped);

            return self::some($unwrapped);
        }

        return self::none();
    }
}
