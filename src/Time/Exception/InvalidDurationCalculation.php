<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class InvalidDurationCalculation extends \RuntimeException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Duration calculation resulted in an invalid value (infinity or NaN)', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
