<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class DurationOverflow extends \OverflowException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Duration operation resulted in overflow', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
