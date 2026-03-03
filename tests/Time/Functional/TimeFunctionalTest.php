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
        $measure = static function(callable $operation): Duration {
            $start = SystemTime::now();
            $operation();

            return SystemTime::now()->durationSince($start)->unwrapOr(Duration::zero());
        };

        $durations = Sequence::of(
            $measure(static fn() => \usleep(1000)),
            $measure(static fn() => \usleep(5000)),
            $measure(static fn() => \usleep(10000)),
        );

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
        $now = SystemTime::now();

        $delays = Sequence::of(
            Duration::zero(),
            Duration::ofMillis(10),
            Duration::ofSeconds(1),
            Duration::ofMinutes(5),
        );

        $scheduledTimes = $delays->map(
            static fn(Duration $delay) => $now->add($delay)->unwrapOr($now),
        );

        $this->assertSame(4, $scheduledTimes->size());

        $scheduledTimes->first()
            ->flatMap(
                static fn(SystemTime $first) => $scheduledTimes
                    ->last()
                    ->map(static fn(SystemTime $last) => ['first' => $first, 'last' => $last]),
            )
            ->inspect(
                fn(array $bounds) => $bounds['last']
                    ->durationSince($bounds['first'])
                    ->inspect(function(Duration $totalDelay) {
                        $expectedDelay = Duration::ofMinutes(5);
                        $diff = $totalDelay->absDiff($expectedDelay);
                        $this->assertLessThan(1000, $diff->toNanos());
                    }),
            );
    }

    public function testRateLimitingSimulation(): void
    {
        $rateLimitWindow = Duration::ofSeconds(1);
        $maxRequests = 5;

        $requests = Sequence::new();

        for ($i = 0; $i < 10; $i++) {
            $requestTime = SystemTime::now();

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

            if ($i < 5) {
                $this->assertTrue($allowed, "Request $i should be allowed");
            }

            \usleep(100_000);
        }

        $this->assertLessThanOrEqual($maxRequests, $requests->size());
    }

    public function testPerformanceBenchmarking(): void
    {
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

        $benchmark = static function(callable $algorithm) use ($testData): Duration {
            $iterations = 10;

            $totalDuration = Sequence::ofArray(\range(1, $iterations))
                ->map(
                    static function() use ($algorithm, $testData) {
                        $start = SystemTime::now();
                        $algorithm($testData);

                        return SystemTime::now()->durationSince($start)->unwrapOr(Duration::zero());
                    },
                )
                ->fold(
                    static fn(Duration $acc, Duration $d) => $acc->add($d)->unwrapOr($acc),
                    Duration::zero(),
                );

            return $totalDuration->div($iterations)->unwrapOr(Duration::zero());
        };

        $bubbleSortAvg = $benchmark($algorithms['bubble_sort']);
        $phpSortAvg = $benchmark($algorithms['php_sort']);

        $this->assertTrue(
            $phpSortAvg->lt($bubbleSortAvg),
            'PHP sort should be faster than bubble sort',
        );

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
        $workDayStart = SystemTime::ofTimestamp(\mktime(9, 0, 0, 6, 15, 2023)); // 9 AM

        $breakDurations = Sequence::of(
            Duration::ofMinutes(15),
            Duration::ofHours(1),
            Duration::ofMinutes(15),
        );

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

        $this->assertEquals(9 * 3600, $times['total']->toSeconds());
        $this->assertEquals((15 + 60 + 15) * 60, $totalBreakTime->toSeconds());
        $this->assertEquals((9 * 60 - 90) * 60, $times['work']->toSeconds());

        $standardWorkDay = Duration::ofHours(8);
        $actualWorkTime = $times['work'];

        $deviation = $actualWorkTime->gt($standardWorkDay)
            ? $actualWorkTime->sub($standardWorkDay)->map(static fn(Duration $d) => ['overtime' => $d])
            : $standardWorkDay->sub($actualWorkTime)->map(static fn(Duration $d) => ['shortfall' => $d]);

        $deviation->inspect(static function(array $d) {
            if (isset($d['shortfall'])) {
                self::assertEquals(30 * 60, $d['shortfall']->toSeconds());
            }
        });
    }

    public function testAgeCalculation(): void
    {
        $birthDate = new \DateTimeImmutable('1990-06-15 10:30:00 UTC');
        $currentDate = new \DateTimeImmutable('2023-06-15 15:45:30 UTC');

        $birthTime = SystemTime::ofDateTimeImmutable($birthDate)->unwrap();
        $currentTime = SystemTime::ofDateTimeImmutable($currentDate)->unwrap();

        $age = $currentTime->durationSince($birthTime)->unwrap();

        $yearsInSeconds = 365.25 * 24 * 3600;
        $ageInYears = (float)$age->toSeconds() / $yearsInSeconds;

        $this->assertGreaterThan(32, $ageInYears);
        $this->assertLessThan(34, $ageInYears);

        $totalDays = $age->toSeconds() / (24 * 3600);
        $this->assertGreaterThan(12000, $totalDays);
        $this->assertLessThan(13000, $totalDays);
    }

    public function testCachingWithTTL(): void
    {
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

                return;
            }

            return $entry['value'];
        };

        $setValue('fast', 'quick_data', Duration::ofMillis(500));
        $setValue('normal', 'normal_data');
        $setValue('long', 'persistent_data', Duration::ofSeconds(5));

        $this->assertEquals('quick_data', $getValue('fast'));
        $this->assertEquals('normal_data', $getValue('normal'));
        $this->assertEquals('persistent_data', $getValue('long'));

        \usleep(600_000);

        $this->assertNull($getValue('fast'));
        $this->assertEquals('normal_data', $getValue('normal'));
        $this->assertEquals('persistent_data', $getValue('long'));

        \usleep(1_500_000);

        $this->assertNull($getValue('fast'));
        $this->assertNull($getValue('normal'));
        $this->assertEquals('persistent_data', $getValue('long'));
    }

    public function testEventTimeline(): void
    {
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

        $events
            ->windows(2)
            ->forEach(
                static function(Sequence $pair) {
                    $prev = $pair->get(0)->unwrap();
                    $curr = $pair->get(1)->unwrap();
                    self::assertTrue($curr['timestamp']->ge($prev['timestamp']));
                },
            );

        $totalDuration = $events->last()->unwrap()['relative_time'];
        $this->assertEquals(2, $totalDuration->toSeconds());

        $earlyEvents = $events->filter(static fn($event) => $event['relative_time']->lt(Duration::ofMillis(500)), );
        $this->assertSame(3, $earlyEvents->size());

        $lateEvents = $events->filter(
            static fn($event) => $event['relative_time']->gt(Duration::ofMillis(500)),
        );
        $this->assertSame(2, $lateEvents->size());
    }

    public function testTimeBasedDecisions(): void
    {
        $businessHoursStart = 9;
        $businessHoursEnd = 17;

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
        $tasks = Sequence::of(
            Duration::ofDays(3),
            Duration::ofDays(5),
            Duration::ofWeeks(2),
            Duration::ofDays(4),
            Duration::ofHours(8),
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

        $expectedSeconds = (26 * 24 + 8) * 3600;
        $this->assertEquals($expectedSeconds, $totalDuration->toSeconds());

        $bufferSeconds = (int)((float)$totalDuration->toSeconds() * 0.2); // 20% buffer
        $bufferDuration = Duration::ofSeconds($bufferSeconds);
        $totalWithBuffer = $totalDuration->add($bufferDuration)->unwrap();

        $expectedWithBuffer = ($expectedSeconds * 1.2);
        $actualWithBuffer = (float)$totalWithBuffer->toSeconds();
        $this->assertEqualsWithDelta($expectedWithBuffer, $actualWithBuffer, $expectedSeconds * 0.1); // Allow 10% tolerance
    }

    public function testHighPrecisionTiming(): void
    {
        $start = SystemTime::now();

        $x = 0;

        for ($i = 0; $i < 1000; $i++) {
            $x += $i;
        }

        $duration = SystemTime::now()->durationSince($start)->unwrapOr(Duration::zero());

        $this->assertGreaterThan(0, $duration->toNanos());
        $this->assertLessThan(1_000_000, $duration->toNanos());

        $nano1 = Duration::ofNanos(123_456_789);
        $nano2 = Duration::ofNanos(987_654_321);
        $sum = $nano1->add($nano2)->unwrap();

        $this->assertEquals(123_456_789 + 987_654_321, $sum->toNanos());
        $this->assertEquals(1, $sum->toSeconds());
        $this->assertEquals(111_111_110, $sum->subsecNanos());
    }
}
