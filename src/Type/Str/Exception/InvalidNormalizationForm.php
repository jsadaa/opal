<?php

declare(strict_types = 1);

namespace Opal\Type\Str\Exception;

final class InvalidNormalizationForm extends \InvalidArgumentException implements StrExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
