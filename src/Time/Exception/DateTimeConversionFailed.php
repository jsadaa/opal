<?php

declare(strict_types = 1);

namespace Opal\Time\Exception;

final class DateTimeConversionFailed extends \RuntimeException implements TimeExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Failed to convert between SystemTime and DateTimeImmutable', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
