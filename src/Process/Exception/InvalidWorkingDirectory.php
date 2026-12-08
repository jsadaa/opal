<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class InvalidWorkingDirectory extends \InvalidArgumentException implements ProcessExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $path, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct("Working directory does not exist: {$path}", $code, $previous);
    }
}
