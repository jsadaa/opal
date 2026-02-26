<?php

declare(strict_types = 1);

namespace Opal\Type\Str\Exception;

final class InvalidUTF8Sequences extends \RuntimeException implements StrExceptionInterface
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
