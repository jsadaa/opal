<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class AlreadyExists extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(string $message = 'File or directory already exists', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
