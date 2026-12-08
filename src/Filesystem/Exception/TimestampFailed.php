<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class TimestampFailed extends \RuntimeException implements FilesystemExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Failed to set timestamps on file', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
