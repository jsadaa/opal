<?php

declare(strict_types = 1);

namespace Opal\Type\Integer\Exception;

final class NegativeExponent extends \InvalidArgumentException implements IntegerExceptionInterface
{
    public function __construct()
    {
        parent::__construct('Negative exponent is not supported for integer exponentiation');
    }
}
