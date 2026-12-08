<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class TimeReversal extends \LogicException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Invalid temporal order in time operation', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
