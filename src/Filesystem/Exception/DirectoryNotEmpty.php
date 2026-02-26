<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class DirectoryNotEmpty extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(string $message = 'Directory is not empty', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
