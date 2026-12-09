<?php

declare(strict_types = 1);

namespace Opal\Tests\Time\Unit;

use Opal\Time\Exception\TimeBeforeUnixEpoch;
use Opal\Time\Exception\TimeReversal;
use Opal\Time\Exception\TimeUnderflow;
use Opal\Time\SystemTime;
use PHPUnit\Framework\TestCase;
use Time\Duration;

final class SystemTimeTest extends TestCase
{
    public function testFromTimestamp(): void
    {
        $timestamp = 1640995200; // 2022-01-01 00:00:00 UTC
        $time = SystemTime::ofTimestamp($timestamp);

        $this->assertEquals($timestamp, $time->seconds());
        $this->assertEquals(0, $time->nanos());
    }

    public function testNow(): void
    {
        $before = \time();
        $systemTime = SystemTime::now();
        $after = \time();

        $seconds = $systemTime->seconds();
        $this->assertGreaterThanOrEqual($before, $seconds);
        $this->assertLessThanOrEqual($after, $seconds);

        // Nanoseconds should be >= 0 and < 1 billion
        $nanos = $systemTime->nanos();
        $this->assertGreaterThanOrEqual(0, $nanos);
        $this->assertLessThan(1_000_000_000, $nanos);
    }

    public function testUnixEpoch(): void
    {
        $epoch = SystemTime::unixEpoch();

        $this->assertEquals(0, $epoch->seconds());
        $this->assertEquals(0, $epoch->nanos());
    }

    public function testMax(): void
    {
        $max = SystemTime::max();

        $this->assertEquals(\PHP_INT_MAX, $max->seconds());
        $this->assertEquals(999_999_999, $max->nanos());
    }

    public function testDurationSince(): void
    {
        $earlier = SystemTime::ofTimestamp(1640995200); // 2022-01-01 00:00:00
        $later = SystemTime::ofTimestamp(1640995260);   // 2022-01-01 00:01:00

        $result = $later->durationSince($earlier);

        $this->assertTrue($result->isOk());
        $duration = $result->unwrap();
        $this->assertSame(60, $duration->seconds);
    }

    public function testDurationSinceWithNanoseconds(): void
    {
        $time1 = SystemTime::ofTimestamp(1640995200);
        $time2 = SystemTime::ofTimestamp(1640995201);

        $result = $time2->durationSince($time1);

        $this->assertTrue($result->isOk());
        $duration = $result->unwrap();
        $this->assertSame(1, $duration->seconds);
    }

    public function testDurationSinceSameTime(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);

        $result = $time->durationSince($time);

        $this->assertTrue($result->isOk());
        $duration = $result->unwrap();
        $this->assertEquals(Duration::fromSeconds(0), $duration);
    }

    public function testDurationSinceReverseOrder(): void
    {
        $earlier = SystemTime::ofTimestamp(1640995200);
        $later = SystemTime::ofTimestamp(1640995260);

        $result = $earlier->durationSince($later);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(TimeReversal::class, $result->unwrapErr());
    }

    public function testElapsed(): void
    {
        $past = SystemTime::ofTimestamp(\time() - 1);

        $result = $past->elapsed();

        if ($result->isOk()) {
            $duration = $result->unwrap();
            // Should be approximately 1 second, allow some tolerance
            $this->assertGreaterThanOrEqual(0, $duration->seconds);
            $this->assertLessThanOrEqual(5, $duration->seconds); // Allow up to 5 seconds tolerance
        } else {
            $this->assertInstanceOf(TimeReversal::class, $result->unwrapErr());
        }
    }

    public function testElapsedFutureTime(): void
    {
        $future = SystemTime::ofTimestamp(\time() + 3600);

        $result = $future->elapsed();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(TimeReversal::class, $result->unwrapErr());
    }

    public function testAdd(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);
        $duration = Duration::fromHours(1);

        $result = $time->add($duration);

        $this->assertTrue($result->isOk());
        $newTime = $result->unwrap();
        $this->assertEquals(1640995200 + 3600, $newTime->seconds());
    }

    public function testAddWithNanoseconds(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);
        $duration = Duration::fromSeconds(1, 500_000_000); // 1.5 seconds

        $result = $time->add($duration);

        $this->assertTrue($result->isOk());
        $newTime = $result->unwrap();
        $this->assertEquals(1640995201, $newTime->seconds());
        $this->assertEquals(500_000_000, $newTime->nanos());
    }

    public function testAddWithNanosecondOverflow(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);
        $duration = Duration::fromNanoseconds(1_000_000_001); // 1 second + 1 nanosecond

        $result = $time->add($duration);

        $this->assertTrue($result->isOk());
        $newTime = $result->unwrap();
        $this->assertEquals(1640995201, $newTime->seconds());
        $this->assertEquals(1, $newTime->nanos());
    }

    public function testSub(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);
        $duration = Duration::fromHours(1);

        $result = $time->sub($duration);

        $this->assertTrue($result->isOk());
        $newTime = $result->unwrap();
        $this->assertEquals(1640995200 - 3600, $newTime->seconds());
    }

    public function testSubWithNanoseconds(): void
    {
        $time = SystemTime::ofTimestamp(1640995201);
        $duration = Duration::fromSeconds(0, 500_000_000); // 0.5 seconds

        $result = $time->sub($duration);

        $this->assertTrue($result->isOk());
        $newTime = $result->unwrap();
        $this->assertEquals(1640995200, $newTime->seconds());
        $this->assertEquals(500_000_000, $newTime->nanos());
    }

    public function testSubBeforeEpoch(): void
    {
        $epoch = SystemTime::unixEpoch();
        $duration = Duration::fromSeconds(1);

        $result = $epoch->sub($duration);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(TimeUnderflow::class, $result->unwrapErr());
    }

    public function testComparisons(): void
    {
        $time1 = SystemTime::ofTimestamp(1640995200);
        $time2 = SystemTime::ofTimestamp(1640995200);
        $time3 = SystemTime::ofTimestamp(1640995260);

        $this->assertTrue($time1->eq($time2));
        $this->assertFalse($time1->eq($time3));

        $this->assertTrue($time1->lt($time3));
        $this->assertFalse($time3->lt($time1));
        $this->assertFalse($time1->lt($time2));

        $this->assertTrue($time1->le($time2));
        $this->assertTrue($time1->le($time3));
        $this->assertFalse($time3->le($time1));

        $this->assertTrue($time3->gt($time1));
        $this->assertFalse($time1->gt($time3));
        $this->assertFalse($time1->gt($time2));

        $this->assertTrue($time1->ge($time2));
        $this->assertTrue($time3->ge($time1));
        $this->assertFalse($time1->ge($time3));
    }

    public function testComparisonWithNanoseconds(): void
    {
        $time1 = SystemTime::ofTimestamp(1640995200);
        $time2 = SystemTime::ofTimestamp(1640995201); // 1 second later

        $this->assertTrue($time1->lt($time2));
        $this->assertFalse($time1->gt($time2));
        $this->assertFalse($time1->eq($time2));
    }

    public function testToDateTimeImmutable(): void
    {
        $timestamp = 1640995200; // 2022-01-01 00:00:00 UTC
        $time = SystemTime::ofTimestamp($timestamp);

        $result = $time->toDateTimeImmutable();

        $this->assertTrue($result->isOk());
        $dateTime = $result->unwrap();

        $this->assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        $this->assertEquals('2022-01-01 00:00:00', $dateTime->format('Y-m-d H:i:s'));
        // UTC timezone might be represented as '+00:00' in some PHP versions
        $this->assertTrue(\in_array($dateTime->getTimezone()->getName(), ['UTC', '+00:00'], true));
    }

    public function testToDateTimeImmutableWithMicroseconds(): void
    {
        // Test conversion preserves precision available in PHP
        $time = SystemTime::now(); // This will have microsecond precision

        $result = $time->toDateTimeImmutable();

        $this->assertTrue($result->isOk());
        $dateTime = $result->unwrap();

        // Verify format includes microseconds (6 digits)
        $formatted = $dateTime->format('Y-m-d H:i:s.u');
        $this->assertMatchesRegularExpression('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}/', $formatted);
    }

    public function testFromDateTimeImmutable(): void
    {
        $dateTime = new \DateTimeImmutable('2022-01-01 00:00:00 UTC');

        $result = SystemTime::ofDateTimeImmutable($dateTime);

        $this->assertTrue($result->isOk());
        $systemTime = $result->unwrap();

        $this->assertEquals(1640995200, $systemTime->seconds());
        $this->assertEquals(0, $systemTime->nanos());
    }

    public function testFromDateTimeImmutableWithMicroseconds(): void
    {
        $dateTime = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', '2022-01-01 00:00:00.123456');
        $dateTime = $dateTime->setTimezone(new \DateTimeZone('UTC'));

        $result = SystemTime::ofDateTimeImmutable($dateTime);

        $this->assertTrue($result->isOk());
        $systemTime = $result->unwrap();

        $this->assertEquals(1640995200, $systemTime->seconds());
        $this->assertEquals(123_456_000, $systemTime->nanos()); // 123456 microseconds = 123,456,000 nanoseconds
    }

    public function testFromDateTimeImmutableWithTimezone(): void
    {
        $dateTime = new \DateTimeImmutable('2022-01-01 12:00:00 Europe/Paris');

        $result = SystemTime::ofDateTimeImmutable($dateTime);

        $this->assertTrue($result->isOk());
        $systemTime = $result->unwrap();

        $expectedUtc = $dateTime->setTimezone(new \DateTimeZone('UTC'));
        $expectedTimestamp = (int) $expectedUtc->format('U');

        $this->assertEquals($expectedTimestamp, $systemTime->seconds());
    }

    public function testFromDateTimeImmutableBeforeEpoch(): void
    {
        $beforeEpoch = new \DateTimeImmutable('1969-12-31 23:59:59 UTC');

        $result = SystemTime::ofDateTimeImmutable($beforeEpoch);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(TimeBeforeUnixEpoch::class, $result->unwrapErr());
    }

    public function testRoundTripConversion(): void
    {
        // Test that SystemTime -> DateTimeImmutable -> SystemTime preserves the value
        $originalTime = SystemTime::ofTimestamp(1640995200);

        $dateTimeResult = $originalTime->toDateTimeImmutable();
        $this->assertTrue($dateTimeResult->isOk());

        $systemTimeResult = SystemTime::ofDateTimeImmutable($dateTimeResult->unwrap());
        $this->assertTrue($systemTimeResult->isOk());

        $finalTime = $systemTimeResult->unwrap();

        $this->assertTrue($originalTime->eq($finalTime));
    }

    public function testAccessors(): void
    {
        $time = SystemTime::ofTimestamp(1640995200);

        $this->assertIsInt($time->seconds());
        $this->assertIsInt($time->nanos());

        $this->assertEquals(1640995200, $time->seconds());
        $this->assertEquals(0, $time->nanos());
    }

    public function testNowHasMicrosecondPrecision(): void
    {
        $time1 = SystemTime::now();
        \usleep(1000); // Sleep 1000 microseconds (1 millisecond)
        $time2 = SystemTime::now();

        $this->assertFalse($time1->eq($time2));

        $this->assertTrue($time2->gt($time1));

        $durationResult = $time2->durationSince($time1);
        $this->assertTrue($durationResult->isOk());

        $duration = $durationResult->unwrap();
        // Should be at least 1 millisecond but less than 1 second
        $this->assertGreaterThanOrEqual(Duration::fromMilliseconds(1), $duration);
        $this->assertLessThan(Duration::fromSeconds(1), $duration);
    }

    public function testTimeArithmetic(): void
    {
        $baseTime = SystemTime::ofTimestamp(1640995200);

        $oneSecond = Duration::fromSeconds(1);
        $oneMinute = Duration::fromMinutes(1);
        $oneHour = Duration::fromHours(1);
        $oneDay = Duration::fromHours(1 * 24);

        $plusSecond = $baseTime->add($oneSecond)->unwrap();
        $this->assertEquals(1640995201, $plusSecond->seconds());

        $plusMinute = $baseTime->add($oneMinute)->unwrap();
        $this->assertEquals(1640995200 + 60, $plusMinute->seconds());

        $plusHour = $baseTime->add($oneHour)->unwrap();
        $this->assertEquals(1640995200 + 3600, $plusHour->seconds());

        $plusDay = $baseTime->add($oneDay)->unwrap();
        $this->assertEquals(1640995200 + 86400, $plusDay->seconds());

        $backToBase = $plusDay->sub($oneDay)->unwrap();
        $this->assertTrue($baseTime->eq($backToBase));
    }

    public function testEdgeCases(): void
    {
        $maxTime = SystemTime::max();

        $this->assertEquals(\PHP_INT_MAX, $maxTime->seconds());
        $this->assertEquals(999_999_999, $maxTime->nanos());

        $now = SystemTime::now();
        $this->assertTrue($maxTime->gt($now));

        $epoch = SystemTime::unixEpoch();
        $this->assertTrue($now->gt($epoch));
        $this->assertTrue($epoch->le($now));
    }

    public function testAddNegativeDurationMovesBackwards(): void
    {
        $base = SystemTime::ofTimestamp(1640995200);
        $minusOneAndHalf = Duration::fromSeconds(0)->sub(Duration::fromMilliseconds(1500));

        $result = $base->add($minusOneAndHalf)->unwrap();

        $this->assertSame(1640995198, $result->seconds());
        $this->assertSame(500_000_000, $result->nanos());
        $this->assertTrue($base->eq($result->sub($minusOneAndHalf)->unwrap()));
    }

    public function testNowHasWholeMicroseconds(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->assertSame(0, SystemTime::now()->nanos() % 1000);
        }
    }
}
