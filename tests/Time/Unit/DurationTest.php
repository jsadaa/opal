<?php

declare(strict_types = 1);

namespace Opal\Tests\Time\Unit;

use Opal\Time\Duration;
use Opal\Time\Exception\ZeroDuration;
use PHPUnit\Framework\TestCase;

final class DurationTest extends TestCase
{
    public function testNew(): void
    {
        $duration = Duration::new(5, 500_000_000);
        $this->assertEquals(5, $duration->toSeconds());
        $this->assertEquals(500_000_000, $duration->subsecNanos());
    }

    public function testOfSeconds(): void
    {
        $duration = Duration::ofSeconds(10);
        $this->assertEquals(10, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testOfMillis(): void
    {
        $duration = Duration::ofMillis(2500);
        $this->assertEquals(2, $duration->toSeconds());
        $this->assertEquals(500, $duration->subsecMillis());
        $this->assertEquals(500_000_000, $duration->subsecNanos());
    }

    public function testOfMicros(): void
    {
        $duration = Duration::ofMicros(1_500_000);
        $this->assertEquals(1, $duration->toSeconds());
        $this->assertEquals(500_000, $duration->subsecMicros());
        $this->assertEquals(500_000_000, $duration->subsecNanos());
    }

    public function testOfNanos(): void
    {
        $duration = Duration::ofNanos(2_500_000_000);
        $this->assertEquals(2, $duration->toSeconds());
        $this->assertEquals(500_000_000, $duration->subsecNanos());
    }

    public function testOfMinutes(): void
    {
        $duration = Duration::ofMinutes(2);
        $this->assertEquals(120, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testOfHours(): void
    {
        $duration = Duration::ofHours(2);
        $this->assertEquals(7200, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testOfDays(): void
    {
        $duration = Duration::ofDays(1);
        $this->assertEquals(86400, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testOfWeeks(): void
    {
        $duration = Duration::ofWeeks(1);
        $this->assertEquals(604800, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testZero(): void
    {
        $duration = Duration::zero();
        $this->assertTrue($duration->isZero());
        $this->assertEquals(0, $duration->toSeconds());
        $this->assertEquals(0, $duration->subsecNanos());
    }

    public function testIsZero(): void
    {
        $zero = Duration::zero();
        $this->assertTrue($zero->isZero());

        $nonZero = Duration::ofNanos(1);
        $this->assertFalse($nonZero->isZero());

        $nonZeroSeconds = Duration::ofSeconds(1);
        $this->assertFalse($nonZeroSeconds->isZero());
    }

    public function testMaximum(): void
    {
        $max = Duration::maximum();
        $this->assertEquals(\PHP_INT_MAX, $max->toSeconds());
        $this->assertEquals(999_999_999, $max->subsecNanos());
    }

    public function testNanosecond(): void
    {
        $nano = Duration::nanosecond();
        $this->assertEquals(0, $nano->toSeconds());
        $this->assertEquals(1, $nano->subsecNanos());
    }

    public function testMicrosecond(): void
    {
        $micro = Duration::microsecond();
        $this->assertEquals(0, $micro->toSeconds());
        $this->assertEquals(1000, $micro->subsecNanos());
        $this->assertEquals(1, $micro->subsecMicros());
    }

    public function testMillisecond(): void
    {
        $milli = Duration::millisecond();
        $this->assertEquals(0, $milli->toSeconds());
        $this->assertEquals(1_000_000, $milli->subsecNanos());
        $this->assertEquals(1, $milli->subsecMillis());
    }

    public function testSecond(): void
    {
        $second = Duration::second();
        $this->assertEquals(1, $second->toSeconds());
        $this->assertEquals(0, $second->subsecNanos());
    }

    public function testToConversions(): void
    {
        $duration = Duration::new(2, 500_000_000); // 2.5 seconds

        $this->assertEquals(2_500_000_000, $duration->toNanos());
        $this->assertEquals(2_500_000, $duration->toMicros());
        $this->assertEquals(2500, $duration->toMillis());
        $this->assertEquals(2, $duration->toSeconds());
    }

    public function testSubsecondComponents(): void
    {
        $duration = Duration::new(5, 123_456_789);

        $this->assertEquals(123_456_789, $duration->subsecNanos());
        $this->assertEquals(123_456, $duration->subsecMicros());
        $this->assertEquals(123, $duration->subsecMillis());
    }

    public function testAdd(): void
    {
        $dur1 = Duration::ofSeconds(2);
        $dur2 = Duration::ofMillis(500);
        $result = $dur1->add($dur2);

        $this->assertTrue($result->isOk());
        $sum = $result->unwrap();
        $this->assertEquals(2, $sum->toSeconds());
        $this->assertEquals(500_000_000, $sum->subsecNanos());
    }

    public function testAddWithNanosecondOverflow(): void
    {
        $dur1 = Duration::new(1, 999_999_999);
        $dur2 = Duration::new(0, 2);
        $result = $dur1->add($dur2);

        $this->assertTrue($result->isOk());
        $sum = $result->unwrap();
        $this->assertEquals(2, $sum->toSeconds());
        $this->assertEquals(1, $sum->subsecNanos());
    }

    public function testSaturatingAdd(): void
    {
        $dur1 = Duration::ofSeconds(2);
        $dur2 = Duration::ofSeconds(3);
        $sum = $dur1->saturatingAdd($dur2);

        $this->assertEquals(5, $sum->toSeconds());
    }

    public function testSub(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);
        $result = $dur1->sub($dur2);

        $this->assertTrue($result->isOk());
        $diff = $result->unwrap();
        $this->assertEquals(2, $diff->toSeconds());
    }

    public function testSubWithNanosecondBorrowing(): void
    {
        $dur1 = Duration::new(2, 100_000_000);
        $dur2 = Duration::new(0, 200_000_000);
        $result = $dur1->sub($dur2);

        $this->assertTrue($result->isOk());
        $diff = $result->unwrap();
        $this->assertEquals(1, $diff->toSeconds());
        $this->assertEquals(900_000_000, $diff->subsecNanos());
    }

    public function testSaturatingSub(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);
        $diff = $dur1->saturatingSub($dur2);

        $this->assertEquals(2, $diff->toSeconds());

        $underflow = Duration::ofSeconds(3);
        $largerDur = Duration::ofSeconds(5);
        $zero = $underflow->saturatingSub($largerDur);
        $this->assertTrue($zero->isZero());
    }

    public function testMul(): void
    {
        $dur = Duration::ofSeconds(2);
        $result = $dur->mul(3);

        $this->assertTrue($result->isOk());
        $product = $result->unwrap();
        $this->assertEquals(6, $product->toSeconds());
    }

    public function testMulWithFractionalSeconds(): void
    {
        $dur = Duration::new(1, 500_000_000); // 1.5 seconds
        $result = $dur->mul(3);

        $this->assertTrue($result->isOk());
        $product = $result->unwrap();
        $this->assertEquals(4, $product->toSeconds());
        $this->assertEquals(500_000_000, $product->subsecNanos());
    }

    public function testSaturatingMul(): void
    {
        $dur = Duration::ofSeconds(2);
        $product = $dur->saturatingMul(3);

        $this->assertEquals(6, $product->toSeconds());
    }

    public function testDiv(): void
    {
        $dur = Duration::ofSeconds(10);
        $result = $dur->div(2);

        $this->assertTrue($result->isOk());
        $quotient = $result->unwrap();
        $this->assertEquals(5, $quotient->toSeconds());
    }

    public function testDivWithRemainder(): void
    {
        $dur = Duration::ofSeconds(10);
        $result = $dur->div(3);

        $this->assertTrue($result->isOk());
        $quotient = $result->unwrap();
        $this->assertEquals(3, $quotient->toSeconds());
        $this->assertEquals(333_333_333, $quotient->subsecNanos());
    }

    public function testDivByZero(): void
    {
        $dur = Duration::ofSeconds(10);
        $result = $dur->div(0);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ZeroDuration::class, $result->unwrapErr());
    }

    public function testDivByNegative(): void
    {
        $dur = Duration::ofSeconds(10);
        $result = $dur->div(-1);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ZeroDuration::class, $result->unwrapErr());
    }

    public function testDivDuration(): void
    {
        $dur1 = Duration::ofSeconds(10);
        $dur2 = Duration::ofSeconds(5);
        $result = $dur1->divDuration($dur2);

        $this->assertTrue($result->isOk());
        $factor = $result->unwrap();
        $this->assertEquals(2.0, $factor->toFloat());
    }

    public function testDivDurationWithFractional(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(2);
        $result = $dur1->divDuration($dur2);

        $this->assertTrue($result->isOk());
        $factor = $result->unwrap();
        $this->assertEquals(2.5, $factor->toFloat());
    }

    public function testDivDurationByZero(): void
    {
        $dur1 = Duration::ofSeconds(10);
        $dur2 = Duration::zero();
        $result = $dur1->divDuration($dur2);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(ZeroDuration::class, $result->unwrapErr());
    }

    public function testDivDurationZeroNumerator(): void
    {
        $dur1 = Duration::zero();
        $dur2 = Duration::ofSeconds(5);
        $result = $dur1->divDuration($dur2);

        $this->assertTrue($result->isOk());
        $factor = $result->unwrap();
        $this->assertEquals(0.0, $factor->toFloat());
    }

    public function testAbsDiff(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);

        $diff1 = $dur1->absDiff($dur2);
        $diff2 = $dur2->absDiff($dur1);

        $this->assertEquals(2, $diff1->toSeconds());
        $this->assertEquals(2, $diff2->toSeconds());
        $this->assertTrue($diff1->eq($diff2));
    }

    public function testComparisons(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);
        $dur3 = Duration::ofSeconds(5);

        $this->assertTrue($dur1->eq($dur3));
        $this->assertFalse($dur1->eq($dur2));

        $this->assertTrue($dur1->ne($dur2));
        $this->assertFalse($dur1->ne($dur3));

        $this->assertTrue($dur2->lt($dur1));
        $this->assertFalse($dur1->lt($dur2));
        $this->assertFalse($dur1->lt($dur3));

        $this->assertTrue($dur2->le($dur1));
        $this->assertTrue($dur1->le($dur3));
        $this->assertFalse($dur1->le($dur2));

        $this->assertTrue($dur1->gt($dur2));
        $this->assertFalse($dur2->gt($dur1));
        $this->assertFalse($dur1->gt($dur3));

        $this->assertTrue($dur1->ge($dur2));
        $this->assertTrue($dur1->ge($dur3));
        $this->assertFalse($dur2->ge($dur1));
    }

    public function testCmp(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);
        $dur3 = Duration::ofSeconds(5);

        $this->assertEquals(1, $dur1->cmp($dur2));
        $this->assertEquals(-1, $dur2->cmp($dur1));
        $this->assertEquals(0, $dur1->cmp($dur3));
    }

    public function testCmpWithNanoseconds(): void
    {
        $dur1 = Duration::new(1, 500_000_000);
        $dur2 = Duration::new(1, 250_000_000);

        $this->assertEquals(1, $dur1->cmp($dur2));
        $this->assertEquals(-1, $dur2->cmp($dur1));
    }

    public function testMax(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);

        $max = $dur1->max($dur2);
        $this->assertTrue($max->eq($dur1));

        $max2 = $dur2->max($dur1);
        $this->assertTrue($max2->eq($dur1));
    }

    public function testMin(): void
    {
        $dur1 = Duration::ofSeconds(5);
        $dur2 = Duration::ofSeconds(3);

        $min = $dur1->min($dur2);
        $this->assertTrue($min->eq($dur2));

        $min2 = $dur2->min($dur1);
        $this->assertTrue($min2->eq($dur2));
    }

    public function testClamp(): void
    {
        $dur = Duration::ofSeconds(5);
        $min = Duration::ofSeconds(3);
        $max = Duration::ofSeconds(7);

        $clamped = $dur->clamp($min, $max);
        $this->assertTrue($clamped->eq($dur));

        $low = Duration::ofSeconds(1);
        $clampedLow = $low->clamp($min, $max);
        $this->assertTrue($clampedLow->eq($min));

        $high = Duration::ofSeconds(10);
        $clampedHigh = $high->clamp($min, $max);
        $this->assertTrue($clampedHigh->eq($max));
    }

    public function testConstants(): void
    {
        $this->assertEquals(1_000, Duration::NANOS_PER_MICRO);
        $this->assertEquals(1_000_000, Duration::NANOS_PER_MILLI);
        $this->assertEquals(1_000_000_000, Duration::NANOS_PER_SECOND);
        $this->assertEquals(1_000, Duration::MILLIS_PER_SECOND);
        $this->assertEquals(1_000_000, Duration::MICROS_PER_SECOND);
        $this->assertEquals(60, Duration::SECONDS_PER_MINUTE);
        $this->assertEquals(3_600, Duration::SECONDS_PER_HOUR);
        $this->assertEquals(86_400, Duration::SECONDS_PER_DAY);
        $this->assertEquals(604_800, Duration::SECONDS_PER_WEEK);
        $this->assertEquals(999_999_999, Duration::MAX_NANOS);
    }

    public function testPrecisionMaintenance(): void
    {
        $duration = Duration::ofNanos(123_456_789);

        $this->assertEquals(0, $duration->toSeconds());
        $this->assertEquals(123_456_789, $duration->subsecNanos());
        $this->assertEquals(123_456, $duration->subsecMicros());
        $this->assertEquals(123, $duration->subsecMillis());
    }

    public function testLargeValues(): void
    {
        $largeDuration = Duration::ofDays(365);
        $expectedSeconds = 365 * 24 * 60 * 60;
        $this->assertEquals($expectedSeconds, $largeDuration->toSeconds());
    }

    public function testEdgeCases(): void
    {
        $maxNanos = Duration::new(0, 999_999_999);
        $this->assertEquals(0, $maxNanos->toSeconds());
        $this->assertEquals(999_999_999, $maxNanos->subsecNanos());

        $oneNano = Duration::nanosecond();
        $result = $maxNanos->add($oneNano);
        $this->assertTrue($result->isOk());
        $overflow = $result->unwrap();
        $this->assertEquals(1, $overflow->toSeconds());
        $this->assertEquals(0, $overflow->subsecNanos());
    }
}
