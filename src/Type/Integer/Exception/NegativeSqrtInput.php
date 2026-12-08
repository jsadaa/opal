<?php

declare(strict_types = 1);

namespace Opal\Type\Integer\Exception;

final class NegativeSqrtInput extends \InvalidArgumentException implements IntegerExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct()
    {
        parent::__construct('Square root is undefined for negative integers');
    }
}
