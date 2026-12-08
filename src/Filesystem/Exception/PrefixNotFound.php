<?php

declare(strict_types = 1);

namespace Opal\Filesystem\Exception;

final class PrefixNotFound extends \InvalidArgumentException implements FilesystemExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Prefix not found in path', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
