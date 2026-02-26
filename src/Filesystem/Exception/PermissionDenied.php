<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class PermissionDenied extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(string $message = 'Permission denied', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
