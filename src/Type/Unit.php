<?php

declare(strict_types = 1);

namespace Opal\Type;

/**
 * The Unit type represents a value that has no meaningful content.
 * It is used as a placeholder for a value that is not needed or relevant, like a success Result returning null.
 *
 * @psalm-immutable
 */
final readonly class Unit
{
    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['Unit' => '()'];
    }
    /**
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self();
    }
}
