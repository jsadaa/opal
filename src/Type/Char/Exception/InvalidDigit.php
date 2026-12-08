<?php

declare(strict_types = 1);

namespace Opal\Type\Char\Exception;

final class InvalidDigit extends \InvalidArgumentException implements CharExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Digit must be between 0 and 9', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
