<?php

declare(strict_types = 1);

namespace Opal\Tests\Collection\Iter;

use Opal\Collection\Iter;
use PHPUnit\Framework\TestCase;

final class IterConversionTest extends TestCase
{
    public function testForeachGivesListKeys(): void
    {
        $iter = Iter::fromArray(['a' => 1, 'b' => 2]);

        $this->assertSame([0 => 1, 1 => 2], \iterator_to_array($iter));
    }

    public function testBreakingOutOfForeachClosesTheSource(): void
    {
        $closed = false;
        $iter = Iter::fromGenerator(static function() use (&$closed): \Generator {
            try {
                yield 1;
                yield 2;
            } finally {
                $closed = true;
            }
        });

        foreach ($iter as $value) {
            break;
        }

        $this->assertTrue($closed);
    }
}
