<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class InvalidCommand extends \InvalidArgumentException implements ProcessExceptionInterface
{
    public function __construct(string $message = 'Command cannot be empty', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
