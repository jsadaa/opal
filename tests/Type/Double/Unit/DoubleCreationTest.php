<?php

declare(strict_types = 1);

namespace Opal\Tests\Type\Double\Unit;

use Opal\Type\Double;
use PHPUnit\Framework\TestCase;

final class DoubleCreationTest extends TestCase
{
    public function testCreateDoubleFromValue(): void
    {
        $double = Double::from(42.5);

        $this->assertSame(42.5, $double->toFloat());
    }

    public function testCreateDoubleFromZero(): void
    {
        $double = Double::from(0.0);

        $this->assertSame(0.0, $double->toFloat());
    }

    public function testCreateDoubleFromNegativeValue(): void
    {
        $double = Double::from(-42.5);

        $this->assertSame(-42.5, $double->toFloat());
    }

    public function testCreateDoubleFromInteger(): void
    {
        $double = Double::from(42);

        $this->assertSame(42.0, $double->toFloat());
    }

    public function testCreateDoubleFromAnotherDouble(): void
    {
        $original = Double::from(42.5);
        $double = Double::from($original);

        $this->assertSame(42.5, $double->toFloat());
        $this->assertNotSame($original, $double, 'Should create a new instance');
    }

    public function testCreateDoubleFromSpecialValues(): void
    {
        $pi = Double::pi();
        $e = Double::e();
        $inf = Double::infinity();
        $negInf = Double::negInfinity();
        $nan = Double::nan();

        $this->assertSame(\M_PI, $pi->toFloat());
        $this->assertSame(\M_E, $e->toFloat());
        $this->assertTrue(\is_infinite($inf->toFloat()));
        $this->assertTrue($inf->toFloat() > 0);
        $this->assertTrue(\is_infinite($negInf->toFloat()));
        $this->assertTrue($negInf->toFloat() < 0);
        $this->assertTrue(\is_nan($nan->toFloat()));
    }

    public function testToString(): void
    {
        $this->assertSame('1.5', (string) Double::from(1.5));
        $this->assertSame('INF', (string) Double::infinity());
        $this->assertSame('NAN', (string) Double::nan());
    }
}
