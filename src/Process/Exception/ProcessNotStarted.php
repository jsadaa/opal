<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class ProcessNotStarted extends \LogicException implements ProcessExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Process has no valid PID', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
