<?php

declare(strict_types = 1);

namespace Opal\Option;

/**
 * @template T
 * @internal
 * @psalm-immutable
 */
final readonly class Some
{
    /** @var T */
    private mixed $value;

    /** @param T $value */
    private function __construct(mixed $value)
    {
        $this->value = $value;
    }

    /**
     * @template U
     * @param U $value
     * @return self<U>
     * @psalm-pure
     */
    public static function from(mixed $value): self
    {
        return new self($value);
    }

    /** @return T */
    public function unwrap(): mixed
    {
        return $this->value;
    }
}
