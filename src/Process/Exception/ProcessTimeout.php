<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class ProcessTimeout extends \RuntimeException implements ProcessExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Process execution timed out', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
