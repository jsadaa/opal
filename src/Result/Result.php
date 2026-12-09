<?php

declare(strict_types = 1);

namespace Opal\Result;

use Opal\Option\Option;
use Opal\Result\Exception\UnwrapError;

/**
 * Ok(value) or Err(error).
 *
 * @template-covariant T
 * @template-covariant E
 * @psalm-immutable
 */
final readonly class Result
{
    /** @var Ok<T>|Err<E> */
    private Ok | Err $value;

    /** @param Ok<T>|Err<E> $value */
    private function __construct(Ok | Err $value)
    {
        $this->value = $value;
    }

    /**
     * @return array<string, mixed>
     * @psalm-suppress ImpureMethodCall
     */
    public function __debugInfo(): array
    {
        if ($this->value instanceof Ok) {
            return ['Ok' => $this->value->unwrap()];
        }

        return ['Err' => $this->value->unwrap()];
    }

    public function isErr(): bool
    {
        return $this->value instanceof Err;
    }

    /** @param callable(E): bool $predicate */
    public function isErrAnd(callable $predicate): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Err && $predicate($this->value->unwrap());
    }

    /**
     * @throws UnwrapError
     * @return T
     */
    public function unwrap(): mixed
    {
        if ($this->value instanceof Ok) {
            /** @var T */
            $value = $this->value->unwrap();

            return $value;
        }

        throw new UnwrapError('Cannot call unwrap() on an Err Result');
    }

    /**
     * @throws UnwrapError
     * @return E
     */
    public function unwrapErr(): mixed
    {
        if ($this->value instanceof Err) {
            /** @var E */
            $value = $this->value->unwrap();

            return $value;
        }

        throw new UnwrapError('Cannot call unwrapErr() on an Ok Result');
    }

    /**
     * @param T $default
     * @return T
     */
    public function unwrapOr(mixed $default): mixed
    {
        if ($this->value instanceof Ok) {
            /** @var T */
            $value = $this->value->unwrap();

            return $value;
        }

        return $default;
    }

    /**
     * @param callable(): T $default
     * @return T
     */
    public function unwrapOrElse(callable $default): mixed
    {
        if ($this->value instanceof Err) {
            /** @psalm-suppress ImpureFunctionCall */
            return $default();
        }

        return $this->value->unwrap();
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @return Result<U, E>
     */
    public function map(callable $mapper): self
    {
        if ($this->value instanceof Err) {
            /** @var Result<U, E> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return self::ok($mapper($this->value->unwrap()));
    }

    /**
     * @template F
     * @param callable(E): F $mapper
     * @return Result<T, F>
     */
    public function mapErr(callable $mapper): self
    {
        if ($this->value instanceof Ok) {
            /** @var Result<T, F> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return self::err($mapper($this->value->unwrap()));
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param U $default
     * @return U
     */
    public function mapOr(callable $mapper, mixed $default): mixed
    {
        if ($this->value instanceof Err) {
            return $default;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($this->value->unwrap());
    }

    /**
     * @template U
     * @param callable(T): U $mapper
     * @param callable(E): U $default
     * @return U
     */
    public function mapOrElse(callable $mapper, callable $default): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Ok
            ? $mapper($this->value->unwrap())
            : $default($this->value->unwrap());
    }

    /**
     * @template F
     * @param F $error
     * @return Result<never, F>
     * @psalm-pure
     */
    public static function err(mixed $error): self
    {
        /** @var Result<never, F> */
        return new self(Err::from($error));
    }

    /**
     * @template U
     * @param U $value
     * @return Result<U, never>
     * @psalm-pure
     */
    public static function ok(mixed $value): self
    {
        /** @var Result<U, never> */
        return new self(Ok::from($value));
    }

    /**
     * Catches any Throwable thrown by $callback into Err.
     *
     * @template U
     * @param callable(): U $callback
     * @return Result<U, \Throwable>
     */
    public static function from(callable $callback): self
    {
        try {
            /** @psalm-suppress ImpureFunctionCall */
            $value = $callback();

            return self::ok($value);
        } catch (\Throwable $e) {
            return self::err($e);
        }
    }

    public function isOk(): bool
    {
        return $this->value instanceof Ok;
    }

    /** @param callable(T): bool $predicate */
    public function isOkAnd(callable $predicate): bool
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Ok && $predicate($this->value->unwrap());
    }

    /**
     * @template U
     * @template V
     * @param callable(T): U $ok
     * @param callable(E): V $err
     * @return U|V
     */
    public function match(callable $ok, callable $err): mixed
    {
        /** @psalm-suppress ImpureFunctionCall */
        return $this->value instanceof Ok
            ? $ok($this->value->unwrap())
            : $err($this->value->unwrap());
    }

    /**
     * Flattens one level of nesting. An Err never becomes Ok: only a nested Err is unwrapped.
     *
     * @return Result<T, E>
     */
    public function flatten(): self
    {
        $inner = $this->value->unwrap();

        return match (true) {
            !$inner instanceof self => $this,
            $this->value instanceof Ok, $inner->isErr() => $inner,
            default => $this,
        };
    }

    /**
     * @param callable(T): void $callback
     * @return Result<T, E>
     */
    public function inspect(callable $callback): self
    {
        if ($this->value instanceof Ok) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($this->value->unwrap());
        }

        return $this;
    }

    /**
     * @param callable(E): void $callback
     * @return Result<T, E>
     */
    public function inspectErr(callable $callback): self
    {
        if ($this->value instanceof Err) {
            /** @psalm-suppress ImpureFunctionCall */
            $callback($this->value->unwrap());
        }

        return $this;
    }

    /** @return Option<T> */
    public function toOption(): Option
    {
        return $this->value instanceof Ok
            ? Option::some($this->value->unwrap())
            : Option::none();
    }

    /**
     * @param Result<T, E> $other
     * @return Result<T, E>
     */
    public function or(self $other): self
    {
        return $this->isOk() ? $this : $other;
    }

    /**
     * @template F
     * @param callable(E): Result<T, F> $fallback
     * @return Result<T, F>
     */
    public function orElse(callable $fallback): self
    {
        if ($this->value instanceof Ok) {
            /** @var Result<T, F> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return $fallback($this->value->unwrap());
    }

    /**
     * @template U
     * @template F
     * @param callable(T): Result<U, F> $mapper
     * @return Result<U, E|F>
     */
    public function flatMap(callable $mapper): self
    {
        if ($this->value instanceof Err) {
            /** @var Result<U, E> */
            return $this;
        }

        /** @psalm-suppress ImpureFunctionCall */
        return $mapper($this->value->unwrap());
    }
}
