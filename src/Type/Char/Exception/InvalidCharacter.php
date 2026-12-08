<?php

declare(strict_types = 1);

namespace Opal\Type\Char\Exception;

final class InvalidCharacter extends \InvalidArgumentException implements CharExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Char must be a single character', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
