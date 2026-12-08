<?php

declare(strict_types = 1);

namespace Opal\Option\Exception;

final class UnwrapError extends \LogicException implements OptionExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Cannot unwrap Option', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
