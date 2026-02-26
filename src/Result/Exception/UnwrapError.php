<?php

declare(strict_types = 1);

namespace Opal\Result\Exception;

final class UnwrapError extends \LogicException implements ResultExceptionInterface
{
    public function __construct(string $message = 'Cannot unwrap Result', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
