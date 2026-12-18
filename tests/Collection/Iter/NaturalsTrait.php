<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;

/** An infinite source, to check that an Iter stops pulling from it. */
trait NaturalsTrait
{
    /**
     * 1, 2, 3…, adding one to $pulled for each element pulled.
     *
     * @return Iter<int>
     */
    private function naturals(int &$pulled): Iter
    {
        return Iter::fromGenerator(static function() use (&$pulled): \Generator {
            for ($n = 1;; $n++) {
                $pulled++;
                yield $n;
            }
        });
    }
}
