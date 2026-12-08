<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class ZeroDuration extends \InvalidArgumentException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Cannot perform operation with zero duration', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
