<?php

declare(strict_types = 1);

namespace Opal\Type;

/**
 * No meaningful value: Ok(Unit) for an operation that succeeds without a result.
 *
 * @psalm-immutable
 */
final readonly class Unit
{
    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['Unit' => '()'];
    }
    /** @psalm-pure */
    public static function new(): self
    {
        return new self();
    }
}
