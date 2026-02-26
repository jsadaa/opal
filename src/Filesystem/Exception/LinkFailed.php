<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class LinkFailed extends \RuntimeException implements FilesystemExceptionInterface
{
    public function __construct(string $message = 'Failed to create hard link', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
