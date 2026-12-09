<?php

declare(strict_types = 1);

namespace Opal\Result;

/**
 * @template T
 * @internal
 * @psalm-immutable
 */
final readonly class Err
{
    /** @var T */
    private mixed $error;

    /** @param T $error */
    private function __construct(mixed $error)
    {
        $this->error = $error;
    }

    /**
     * @template U
     * @param U $error
     * @return Err<U>
     * @psalm-pure
     */
    public static function from(mixed $error): self
    {
        return new self($error);
    }

    /** @return T */
    public function unwrap(): mixed
    {
        return $this->error;
    }
}
