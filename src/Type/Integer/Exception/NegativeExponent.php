<?php

declare(strict_types = 1);

namespace Opal\Type\Integer\Exception;

final class NegativeExponent extends \InvalidArgumentException implements IntegerExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct()
    {
        parent::__construct('Negative exponent is not supported for integer exponentiation');
    }
}
