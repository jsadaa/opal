<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class StreamWriteFailed extends \RuntimeException implements ProcessExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Failed to write to stream', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
