<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class TimeUnderflow extends \UnderflowException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Time operation resulted in underflow', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
