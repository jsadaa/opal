<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class RemoveFailed extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(string $message = 'Failed to remove file or directory', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
