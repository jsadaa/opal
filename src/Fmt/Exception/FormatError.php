<?php

declare(strict_types = 1);

namespace Opal\Fmt\Exception;

final class FormatError extends \InvalidArgumentException implements FmtExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'String format error', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
