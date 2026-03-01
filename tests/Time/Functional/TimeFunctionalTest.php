<?php

declare(strict_types = 1);

namespace Opal\Tests\Time\Functional;

use Opal\Collection\Sequence;
use Opal\Time\Duration;
use Opal\Time\SystemTime;
use PHPUnit\Framework\TestCase;

final class TimeFunctionalTest extends TestCase
{
    public function testTimeMeasurementWorkflow(): void
    {
        // Measure execution time of operations using map/flatMap instead of unwrap
        $measure = static function(callable $operation): Duration {
            $start = SystemTime::now();
            $operation();

            return SystemTime::now()->durationSince($start)->unwrapOr(Duration::zero());
        };

        $durations = Sequence::of(
            $measure(static fn() => \usleep(1000)),   // fast: 1ms
            $measure(static fn() => \usleep(5000)),   // medium: 5ms
            $measure(static fn() => \usleep(10000)),  // slow: 10ms
        );

        // All durations should be positive and under 100ms
        $durations->forEach(static function(Duration $d) {
            self::assertGreaterThan(0, $d->toNanos());
            self::assertLessThan(100_000_000, $d->toNanos());
        });

        $fast = $durations->get(0)->unwrap();
        $slow = $durations->get(2)->unwrap();

        $this->assertTrue($fast->lt($slow), 'fast should be less than slow');
    }

    public function testSchedulingAndTimeouts(): void
    {
        // Simulate a scheduling system with timeouts
        $now = SystemTime::now();

        $delays = Sequence::of(
            Duration::zero(),         // immediate
            Duration::ofMillis(10),   // short
            Duration::ofSeconds(1),   // medium
            Duration::ofMins(5),      // long
        );

        // Schedule tasks using map — no intermediate unwrap
        $scheduledTimes = $delays->map(
            static fn(Duration $delay) => $now->add($delay)->unwrapOr($now),
        );

        $this->assertSame(4, $scheduledTimes->size());

        // Compute total delay between first and last using flatMap chain
        $scheduledTimes->first()
            ->flatMap(static fn(SystemTime $first) => $scheduledTimes->last()
                ->map(static fn(SystemTime $last) => ['first' => $first, 'last' => $last]))
            ->inspect(function(array $bounds) {
                $bounds['last']->durationSince($bounds['first'])
                    ->inspect(function(Duration $totalDelay) {
                        $expectedDelay = Duration::ofMins(5);
                        $diff = $totalDelay->absDiff($expectedDelay);
                        $this->assertLessThan(1000, $diff->toNanos());
                    });
            });
    }

    public function testRateLimitingSimulation(): void
    {
        // Simulate a rate limiting system
        $rateLimitWindow = Duration::ofSeconds(1);
        $maxRequests = 5;

        $requests = Sequence::new();

        // Simulate requests coming in
        for ($i = 0; $i < 10; $i++) {
            $requestTime = SystemTime::now();

            // Clean up old requests outside the window using Sequence::filter
            $requests = $requests->filter(
                static fn(SystemTime $request) => $requestTime
                    ->durationSince($request)
                    ->map(static fn(Duration $age) => $age->lt($rateLimitWindow))
                    ->unwrapOr(false),
            );

            if ($requests->size() < $maxRequests) {
                $requests = $requests->add($requestTime);
                $allowed = true;
            } else {
                $allowed = false;
            }

            // For the first 5 requests, they should be allowed
            if ($i < 5) {
                $this->assertTrue($allowed, "Request $i should be allowed");
            }

            \usleep(100_000); // 100ms between requests
        }

        $this->assertLessThanOrEqual($maxRequests, $requests->size());
    }

    public function testPerformanceBenchmarking(): void
    {
        // Simulate benchmarking different algorithms
        $algorithms = [
            'bubble_sort' => static function(array $data) {
                $n = \count($data);

                for ($i = 0; $i < $n - 1; $i++) {
                    for ($j = 0; $j < $n - $i - 1; $j++) {
                        if ($data[$j] > $data[$j + 1]) {
                            [$data[$j], $data[$j + 1]] = [$data[$j + 1], $data[$j]];
                        }
                    }
                }

                return $data;
            },
            'php_sort' => static function(array $data) {
                \sort($data);

                return $data;
            },
        ];

        $testData = \range(1, 100);
        \shuffle($testData);

        // Benchmark each algorithm using flatMap to chain Duration operations
        $benchmark = static function(callable $algorithm) use ($testData): Duration {
            $iterations = 10;

            $totalDuration = Sequence::ofArray(\range(1, $iterations))
                ->map(static function() use ($algorithm, $testData) {
                    $start = SystemTime::now();
                    $algorithm($testData);

                    return SystemTime::now()->durationSince($start)->unwrapOr(Duration::zero());
                })
                ->fold(
                    static fn(Duration $acc, Duration $d) => $acc->add($d)->unwrapOr($acc),
                    Duration::zero(),
                );

            return $totalDuration->div($iterations)->unwrapOr(Duration::zero());
        };

        $bubbleSortAvg = $benchmark($algorithms['bubble_sort']);
        $phpSortAvg = $benchmark($algorithms['php_sort']);

        // PHP's built-in sort should be faster than bubble sort
        $this->assertTrue(
            $phpSortAvg->lt($bubbleSortAvg),
            'PHP sort should be faster than bubble sort',
        );

        // Both should complete in reasonable time (less than 1 second average)
        Sequence::of($bubbleSortAvg, $phpSortAvg)->forEach(
            static fn(Duration $d) => self::assertLessThan(
                1_000_000_000,
                $d->toNanos(),
                'Algorithm should complete in less than 1 second on average',
            ),
        );
    }

    public function testTimeZoneHandling(): void
    {
        // Test creating times in different time zones and converting
        $utcTime = new \DateTimeImmutable('2023-06-15 12:00:00 UTC');
        $parisTime = new \DateTimeImmutable('2023-06-15 14:00:00 Europe/Paris'); // Same moment, different timezone
        $tokyoTime = new \DateTimeImmutable('2023-06-15 21:00:00 Asia/Tokyo'); // Same moment, different timezone

        $systemUtc = SystemTime::ofDateTimeImmutable($utcTime)->unwrap();
        $systemParis = SystemTime::ofDateTimeImmutable($parisTime)->unwrap();
        $systemTokyo = SystemTime::ofDateTimeImmutable($tokyoTime)->unwrap();

        $this->assertTrue($systemUtc->eq($systemParis));
        $this->assertTrue($systemUtc->eq($systemTokyo));
        $this->assertTrue($systemParis->eq($systemTokyo));

        $backToDateTime = $systemUtc->toDateTimeImmutable()->unwrap();
        $this->assertEquals('2023-06-15 12:00:00', $backToDateTime->format('Y-m-d H:i:s'));
        // UTC timezone might be represented as '+00:00' in some PHP versions
        $this->assertTrue(\in_array($backToDateTime->getTimezone()->getName(), ['UTC', '+00:00'], true));
    }

    public function testDurationCalculationsWorkflow(): void
    {
        // Simulate calculating work hours, breaks, and overtime
        $workDayStart = SystemTime::ofTimestamp(\mktime(9, 0, 0, 6, 15, 2023)); // 9 AM

        $breakDurations = Sequence::of(
            Duration::ofMins(15),   // 11 AM, 15 min break
            Duration::ofHours(1),   // 1 PM, 1 hour lunch
            Duration::ofMins(15),   // 3:30 PM, 15 min break
        );

        // Compute total break time and work time using flatMap chains
        $totalBreakTime = $breakDurations->fold(
            static fn(Duration $acc, Duration $d) => $acc->add($d)->unwrapOr($acc),
            Duration::zero(),
        );

        $result = $workDayStart->add(Duration::ofHours(9))
            ->flatMap(static fn(SystemTime $end) => $end->durationSince($workDayStart))
            ->flatMap(static fn(Duration $totalTime) => $totalTime->sub($totalBreakTime)
                ->map(static fn(Duration $workTime) => ['total' => $totalTime, 'work' => $workTime]));

        $this->assertTrue($result->isOk());
        $times = $result->unwrap();

        $this->assertEquals(9 * 3600, $times['total']->toSeconds()); // 9 hours total
        $this->assertEquals((15 + 60 + 15) * 60, $totalBreakTime->toSeconds()); // 1.5 hours breaks
        $this->assertEquals((9 * 60 - 90) * 60, $times['work']->toSeconds()); // 7.5 hours work

        // Overtime/shortfall calculation using match
        $standardWorkDay = Duration::ofHours(8);
        $actualWorkTime = $times['work'];

        $deviation = $actualWorkTime->gt($standardWorkDay)
            ? $actualWorkTime->sub($standardWorkDay)->map(static fn(Duration $d) => ['overtime' => $d])
            : $standardWorkDay->sub($actualWorkTime)->map(static fn(Duration $d) => ['shortfall' => $d]);

        $deviation->inspect(static function(array $d) {
            if (isset($d['shortfall'])) {
                self::assertEquals(30 * 60, $d['shortfall']->toSeconds()); // 30 minutes short
            }
        });
    }

    public function testAgeCalculation(): void
    {
        // Test calculating ages and time periods
        $birthDate = new \DateTimeImmutable('1990-06-15 10:30:00 UTC');
        $currentDate = new \DateTimeImmutable('2023-06-15 15:45:30 UTC');

        $birthTime = SystemTime::ofDateTimeImmutable($birthDate)->unwrap();
        $currentTime = SystemTime::ofDateTimeImmutable($currentDate)->unwrap();

        $age = $currentTime->durationSince($birthTime)->unwrap();

        // Calculate years (approximately)
        $yearsInSeconds = 365.25 * 24 * 3600; // Account for leap years
        $ageInYears = (float)$age->toSeconds() / $yearsInSeconds;

        $this->assertGreaterThan(32, $ageInYears);
        $this->assertLessThan(34, $ageInYears);

        $totalDays = $age->toSeconds() / (24 * 3600);
        $this->assertGreaterThan(12000, $totalDays); // More than 12000 days
        $this->assertLessThan(13000, $totalDays); // Less than 13000 days
    }

    public function testCachingWithTTL(): void
    {
        // Simulate a cache system with time-to-live
        $cache = [];
        $defaultTTL = Duration::ofSeconds(2);

        $setValue = static function(string $key, $value, ?Duration $ttl = null) use (&$cache, $defaultTTL) {
            $ttl = $ttl ?? $defaultTTL;
            $cache[$key] = [
                'value' => $value,
                'expires_at' => SystemTime::now()->add($ttl)->unwrap(),
            ];
        };

        $getValue = static function(string $key) use (&$cache) {
            if (!isset($cache[$key])) {
                return;
            }

            $entry = $cache[$key];
            $now = SystemTime::now();

            if ($now->gt($entry['expires_at'])) {
                unset($cache[$key]);

                return; // Expired
            }

            return $entry['value'];
        };

        $setValue('fast', 'quick_data', Duration::ofMillis(500));
        $setValue('normal', 'normal_data'); // Uses default TTL
        $setValue('long', 'persistent_data', Duration::ofSeconds(5));

        $this->assertEquals('quick_data', $getValue('fast'));
        $this->assertEquals('normal_data', $getValue('normal'));
        $this->assertEquals('persistent_data', $getValue('long'));

        \usleep(600_000); // 600ms

        $this->assertNull($getValue('fast')); // Should be expired
        $this->assertEquals('normal_data', $getValue('normal')); // Should still be valid
        $this->assertEquals('persistent_data', $getValue('long')); // Should still be valid

        // Wait for normal cache to expire
        \usleep(1_500_000); // Additional 1.5s (total 2.1s)

        $this->assertNull($getValue('fast')); // Still expired
        $this->assertNull($getValue('normal')); // Should now be expired
        $this->assertEquals('persistent_data', $getValue('long')); // Should still be valid
    }

    public function testEventTimeline(): void
    {
        // Simulate tracking events over time
        $startTime = SystemTime::now();

        $makeEvent = static fn(string $type, string $description, ?Duration $delay = null) => [
            'type' => $type,
            'description' => $description,
            'timestamp' => $delay ? $startTime->add($delay)->unwrap() : SystemTime::now(),
            'relative_time' => $delay ?? Duration::zero(),
        ];

        $events = Sequence::of(
            $makeEvent('start', 'Process started'),
            $makeEvent('init', 'Initialization complete', Duration::ofMillis(100)),
            $makeEvent('work', 'Work phase started', Duration::ofMillis(250)),
            $makeEvent('checkpoint', 'Checkpoint reached', Duration::ofSeconds(1)),
            $makeEvent('complete', 'Process completed', Duration::ofSeconds(2)),
        );

        // Verify chronological ordering using windows
        $events->windows(2)->forEach(static function(Sequence $pair) {
            $prev = $pair->get(0)->unwrap();
            $curr = $pair->get(1)->unwrap();
            self::assertTrue($curr['timestamp']->ge($prev['timestamp']));
        });

        $totalDuration = $events->last()->unwrap()['relative_time'];
        $this->assertEquals(2, $totalDuration->toSeconds());

        $earlyEvents = $events->filter(
            static fn($event) => $event['relative_time']->lt(Duration::ofMillis(500)),
        );
        $this->assertSame(3, $earlyEvents->size()); // start, init, work

        $lateEvents = $events->filter(
            static fn($event) => $event['relative_time']->gt(Duration::ofMillis(500)),
        );
        $this->assertSame(2, $lateEvents->size()); // checkpoint, complete
    }

    public function testTimeBasedDecisions(): void
    {
        // Simulate making decisions based on time conditions
        $businessHoursStart = 9; // 9 AM
        $businessHoursEnd = 17;  // 5 PM

        $testTimes = [
            ['hour' => 8, 'expected' => 'before_hours'],
            ['hour' => 10, 'expected' => 'business_hours'],
            ['hour' => 12, 'expected' => 'business_hours'],
            ['hour' => 18, 'expected' => 'after_hours'],
            ['hour' => 22, 'expected' => 'after_hours'],
        ];

        foreach ($testTimes as $test) {
            $dateTime = new \DateTimeImmutable(\sprintf('2023-06-15 %02d:00:00 UTC', $test['hour']));
            $systemTime = SystemTime::ofDateTimeImmutable($dateTime)->unwrap();

            $backToDateTime = $systemTime->toDateTimeImmutable()->unwrap();
            $hour = (int)$backToDateTime->format('H');

            if ($hour < $businessHoursStart) {
                $category = 'before_hours';
            } elseif ($hour >= $businessHoursEnd) {
                $category = 'after_hours';
            } else {
                $category = 'business_hours';
            }

            $this->assertEquals($test['expected'], $category, "Hour {$test['hour']} should be {$test['expected']}");
        }
    }

    public function testDurationArithmetic(): void
    {
        // Test complex duration calculations for project planning
        $tasks = Sequence::of(
            Duration::ofDays(3),      // analysis
            Duration::ofDays(5),      // design
            Duration::ofWeeks(2),     // development
            Duration::ofDays(4),      // testing
            Duration::ofHours(8),     // deployment
        );

        $totalDuration = $tasks->fold(
            static fn(Duration $acc, Duration $d) => $acc->add($d)->unwrap(),
            Duration::zero(),
        );

        $this->assertEquals(3 * 24 * 3600, $tasks->get(0)->unwrap()->toSeconds());
        $this->assertEquals(5 * 24 * 3600, $tasks->get(1)->unwrap()->toSeconds());
        $this->assertEquals(14 * 24 * 3600, $tasks->get(2)->unwrap()->toSeconds());
        $this->assertEquals(4 * 24 * 3600, $tasks->get(3)->unwrap()->toSeconds());
        $this->assertEquals(8 * 3600, $tasks->get(4)->unwrap()->toSeconds());

        // Total should be 26 days and 8 hours
        $expectedSeconds = (26 * 24 + 8) * 3600;
        $this->assertEquals($expectedSeconds, $totalDuration->toSeconds());

        // Calculate with 20% buffer
        $bufferSeconds = (int)((float)$totalDuration->toSeconds() * 0.2); // 20% buffer
        $bufferDuration = Duration::ofSeconds($bufferSeconds);
        $totalWithBuffer = $totalDuration->add($bufferDuration)->unwrap();

        // Should be 120% of original (approximately)
        $expectedWithBuffer = ($expectedSeconds * 1.2);
        $actualWithBuffer = (float)$totalWithBuffer->toSeconds();
        $this->assertEqualsWithDelta($expectedWithBuffer, $actualWithBuffer, $expectedSeconds * 0.1); // Allow 10% tolerance
    }

    public function testHighPrecisionTiming(): void
    {
        // Test nanosecond precision operations
        $start = SystemTime::now();

        // Perform a very quick operation
        $x = 0;

        for ($i = 0; $i < 1000; $i++) {
            $x += $i;
        }

        $end = SystemTime::now();
        $duration = $end->durationSince($start)->unwrap();

        $this->assertGreaterThan(0, $duration->toNanos());
        $this->assertLessThan(1_000_000, $duration->toNanos()); // Less than 1ms

        $nano1 = Duration::ofNanos(123_456_789);
        $nano2 = Duration::ofNanos(987_654_321);
        $sum = $nano1->add($nano2)->unwrap();

        $this->assertEquals(123_456_789 + 987_654_321, $sum->toNanos());
        $this->assertEquals(1, $sum->toSeconds());
        $this->assertEquals(111_111_110, $sum->subsecNanos());
    }
}
