<?php

declare(strict_types = 1);

namespace Opal\Tests\Time\Functional;

use Opal\Collection\Sequence;
use Opal\Time\SystemTime;
use PHPUnit\Framework\TestCase;
use Time\Duration;

final class TimeFunctionalTest extends TestCase
{
    public function testTimeMeasurementWorkflow(): void
    {
        $measure = static function(callable $operation): Duration {
            $start = SystemTime::now();
            $operation();

            return SystemTime::now()->durationSince($start)->unwrapOr(Duration::fromSeconds(0));
        };

        $durations = Sequence::of(
            $measure(static fn() => \usleep(1000)),
            $measure(static fn() => \usleep(5000)),
            $measure(static fn() => \usleep(10000)),
        );

        $durations->forEach(static function(Duration $d) {
            self::assertGreaterThan(Duration::fromSeconds(0), $d);
            self::assertLessThan(Duration::fromMilliseconds(100), $d);
        });

        $fast = $durations->get(0)->unwrap();
        $slow = $durations->get(2)->unwrap();

        $this->assertLessThan($slow, $fast, 'fast should be less than slow');
    }

    public function testSchedulingAndTimeouts(): void
    {
        $now = SystemTime::now();

        $delays = Sequence::of(
            Duration::fromSeconds(0),
            Duration::fromMilliseconds(10),
            Duration::fromSeconds(1),
            Duration::fromMinutes(5),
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
                        $this->assertEquals(Duration::fromMinutes(5), $totalDelay);
                    }),
            );
    }

    public function testRateLimitingSimulation(): void
    {
        $rateLimitWindow = Duration::fromSeconds(1);
        $maxRequests = 5;

        $requests = Sequence::new();

        for ($i = 0; $i < 10; $i++) {
            $requestTime = SystemTime::now();

            $requests = $requests->filter(
                static fn(SystemTime $request) => $requestTime
                    ->durationSince($request)
                    ->map(static fn(Duration $age) => $age < $rateLimitWindow)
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

            $totalDuration = Sequence::fromArray(\range(1, $iterations))
                ->map(
                    static function() use ($algorithm, $testData) {
                        $start = SystemTime::now();
                        $algorithm($testData);

                        return SystemTime::now()->durationSince($start)->unwrapOr(Duration::fromSeconds(0));
                    },
                )
                ->fold(
                    static fn(Duration $acc, Duration $d) => $acc->add($d),
                    Duration::fromSeconds(0),
                );

            return $totalDuration->divideBy($iterations);
        };

        $bubbleSortAvg = $benchmark($algorithms['bubble_sort']);
        $phpSortAvg = $benchmark($algorithms['php_sort']);

        $this->assertLessThan($bubbleSortAvg, $phpSortAvg, 'PHP sort should be faster than bubble sort');

        Sequence::of($bubbleSortAvg, $phpSortAvg)->forEach(
            static fn(Duration $d) => self::assertLessThan(
                Duration::fromSeconds(1),
                $d,
                'Algorithm should complete in less than 1 second on average',
            ),
        );
    }

    public function testTimeZoneHandling(): void
    {
        $utcTime = new \DateTimeImmutable('2023-06-15 12:00:00 UTC');
        $parisTime = new \DateTimeImmutable('2023-06-15 14:00:00 Europe/Paris'); // Same moment, different timezone
        $tokyoTime = new \DateTimeImmutable('2023-06-15 21:00:00 Asia/Tokyo'); // Same moment, different timezone

        $systemUtc = SystemTime::fromDateTimeImmutable($utcTime)->unwrap();
        $systemParis = SystemTime::fromDateTimeImmutable($parisTime)->unwrap();
        $systemTokyo = SystemTime::fromDateTimeImmutable($tokyoTime)->unwrap();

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
        $workDayStart = SystemTime::fromTimestamp(\mktime(9, 0, 0, 6, 15, 2023)); // 9 AM

        $breakDurations = Sequence::of(
            Duration::fromMinutes(15),
            Duration::fromHours(1),
            Duration::fromMinutes(15),
        );

        $totalBreakTime = $breakDurations->fold(
            static fn(Duration $acc, Duration $d) => $acc->add($d),
            Duration::fromSeconds(0),
        );

        $result = $workDayStart->add(Duration::fromHours(9))
            ->flatMap(static fn(SystemTime $end) => $end->durationSince($workDayStart))
            ->map(static fn(Duration $totalTime) => ['total' => $totalTime, 'work' => $totalTime->sub($totalBreakTime)]);

        $this->assertTrue($result->isOk());
        $times = $result->unwrap();

        $this->assertSame(9 * 3600, $times['total']->seconds);
        $this->assertSame((15 + 60 + 15) * 60, $totalBreakTime->seconds);
        $this->assertSame((9 * 60 - 90) * 60, $times['work']->seconds);

        $shortfall = Duration::fromHours(8)->sub($times['work']);

        $this->assertFalse($shortfall->negative);
        $this->assertSame(30 * 60, $shortfall->seconds);
    }

    public function testAgeCalculation(): void
    {
        $birthDate = new \DateTimeImmutable('1990-06-15 10:30:00 UTC');
        $currentDate = new \DateTimeImmutable('2023-06-15 15:45:30 UTC');

        $birthTime = SystemTime::fromDateTimeImmutable($birthDate)->unwrap();
        $currentTime = SystemTime::fromDateTimeImmutable($currentDate)->unwrap();

        $age = $currentTime->durationSince($birthTime)->unwrap();

        $yearsInSeconds = 365.25 * 24 * 3600;
        $ageInYears = (float) $age->seconds / $yearsInSeconds;

        $this->assertGreaterThan(32, $ageInYears);
        $this->assertLessThan(34, $ageInYears);

        $totalDays = $age->seconds / (24 * 3600);
        $this->assertGreaterThan(12000, $totalDays);
        $this->assertLessThan(13000, $totalDays);
    }

    public function testCachingWithTTL(): void
    {
        $cache = [];
        $defaultTTL = Duration::fromSeconds(2);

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

        $setValue('fast', 'quick_data', Duration::fromMilliseconds(500));
        $setValue('normal', 'normal_data');
        $setValue('long', 'persistent_data', Duration::fromSeconds(5));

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
            'relative_time' => $delay ?? Duration::fromSeconds(0),
        ];

        $events = Sequence::of(
            $makeEvent('start', 'Process started'),
            $makeEvent('init', 'Initialization complete', Duration::fromMilliseconds(100)),
            $makeEvent('work', 'Work phase started', Duration::fromMilliseconds(250)),
            $makeEvent('checkpoint', 'Checkpoint reached', Duration::fromSeconds(1)),
            $makeEvent('complete', 'Process completed', Duration::fromSeconds(2)),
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
        $this->assertSame(2, $totalDuration->seconds);

        $earlyEvents = $events->filter(static fn($event) => $event['relative_time'] < Duration::fromMilliseconds(500));
        $this->assertSame(3, $earlyEvents->size());

        $lateEvents = $events->filter(
            static fn($event) => $event['relative_time'] > Duration::fromMilliseconds(500),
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
            $systemTime = SystemTime::fromDateTimeImmutable($dateTime)->unwrap();

            $backToDateTime = $systemTime->toDateTimeImmutable()->unwrap();
            $hour = (int) $backToDateTime->format('H');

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

    public function testHighPrecisionTiming(): void
    {
        $start = SystemTime::now();

        $x = 0;

        for ($i = 0; $i < 1000; $i++) {
            $x += $i;
        }

        $duration = SystemTime::now()->durationSince($start)->unwrapOr(Duration::fromSeconds(0));

        $this->assertGreaterThan(Duration::fromSeconds(0), $duration);
        $this->assertLessThan(Duration::fromMilliseconds(1), $duration);
    }
}
