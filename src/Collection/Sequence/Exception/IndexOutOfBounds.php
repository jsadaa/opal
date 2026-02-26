<?php

declare(strict_types = 1);

namespace Opal\Collection\Sequence\Exception;

use Opal\Collection\Exception\CollectionExceptionInterface;

final class IndexOutOfBounds extends \OutOfBoundsException implements CollectionExceptionInterface
{
    public function __construct(int $index, int $size)
    {
        parent::__construct("Index $index is out of bounds for size $size");
    }
}
