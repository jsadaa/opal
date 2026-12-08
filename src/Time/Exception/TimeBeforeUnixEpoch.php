<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class TimeBeforeUnixEpoch extends \LogicException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Time conversion represents a time before Unix epoch', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
