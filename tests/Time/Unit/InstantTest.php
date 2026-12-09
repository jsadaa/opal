<?php

declare(strict_types = 1);

namespace Opal\Tests\Time\Unit;

use Opal\Time\Instant;
use PHPUnit\Framework\TestCase;
use Time\Duration;

final class InstantTest extends TestCase
{
    public function testNowNeverGoesBack(): void
    {
        $first = Instant::now();
        $second = Instant::now();

        $this->assertTrue($second->ge($first));
        $this->assertTrue($first->le($second));
    }

    public function testElapsedMeasuresTheWait(): void
    {
        $start = Instant::now();
        \usleep(20_000);

        $elapsed = $start->elapsed();

        $this->assertGreaterThanOrEqual(Duration::fromMilliseconds(20), $elapsed);
        $this->assertLessThan(Duration::fromSeconds(5), $elapsed);
    }

    public function testDurationSince(): void
    {
        $earlier = Instant::now();
        \usleep(1_000);
        $later = Instant::now();

        $this->assertGreaterThanOrEqual(Duration::fromMilliseconds(1), $later->durationSince($earlier));
        $this->assertTrue($later->gt($earlier));
        $this->assertTrue($earlier->lt($later));
    }

    public function testDurationSinceLaterInstantIsZero(): void
    {
        $earlier = Instant::now();
        \usleep(1_000);
        $later = Instant::now();

        $duration = $earlier->durationSince($later);

        $this->assertSame(0, $duration->seconds);
        $this->assertSame(0, $duration->nanoseconds);
        $this->assertFalse($duration->negative);
    }

    public function testEq(): void
    {
        $instant = Instant::now();
        \usleep(1_000);

        $this->assertTrue($instant->eq($instant));
        $this->assertFalse($instant->eq(Instant::now()));
    }
}
