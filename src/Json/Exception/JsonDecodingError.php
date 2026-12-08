<?php

declare(strict_types = 1);

namespace Opal\Json\Exception;

final class JsonDecodingError extends \RuntimeException implements JsonExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Json decoding failed', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
