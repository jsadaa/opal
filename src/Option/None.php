<?php

declare(strict_types = 1);

namespace Opal\Option;

/**
 * @internal
 * @psalm-immutable
 */
final readonly class None
{
    private function __construct()
    {
    }

    /** @psalm-pure */
    public static function new(): self
    {
        return new self();
    }
}
