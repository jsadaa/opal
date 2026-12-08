<?php

declare(strict_types = 1);

namespace Opal\Io\Exception;

final class WriteFailed extends \RuntimeException implements IoExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Failed to write to output stream', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
