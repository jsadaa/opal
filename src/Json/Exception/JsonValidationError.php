<?php

declare(strict_types = 1);

namespace Opal\Json\Exception;

final class JsonValidationError extends \RuntimeException implements JsonExceptionInterface
{
    public function __construct(string $message = 'Json validation failed', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
