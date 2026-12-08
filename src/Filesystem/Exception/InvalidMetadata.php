<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class InvalidMetadata extends \RuntimeException implements FilesystemExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Invalid or inaccessible file metadata', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
