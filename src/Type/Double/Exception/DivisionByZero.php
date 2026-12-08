<?php

declare(strict_types = 1);

namespace Opal\Type\Double\Exception;

final class DivisionByZero extends \InvalidArgumentException implements DoubleExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct()
    {
        parent::__construct('Division by zero');
    }
}