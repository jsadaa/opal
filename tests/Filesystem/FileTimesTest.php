<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem;

use Opal\Filesystem\FileTimes;
use Opal\Time\SystemTime;
use PHPUnit\Framework\TestCase;

final class FileTimesTest extends TestCase
{
    public function testCreateFileTimes(): void
    {
        $accessTime = 1609459200; // 2021-01-01 00:00:00
        $modificationTime = 1609545600; // 2021-01-02 00:00:00

        $fileTimes = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($accessTime),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($modificationTime),
            )->unwrap());

        $accessed = $fileTimes->accessed()->unwrap();
        $modified = $fileTimes->modified()->unwrap();

        $this->assertSame($accessTime, $accessed->seconds());
        $this->assertSame($modificationTime, $modified->seconds());
    }

    public function testAccessTimeAsDateTime(): void
    {
        $accessTime = 1609459200; // 2021-01-01 00:00:00
        $modificationTime = 1609545600; // 2021-01-02 00:00:00

        $fileTimes = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($accessTime),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($modificationTime),
            )->unwrap());

        $dateTime = $fileTimes
            ->accessed()
            ->unwrap()
            ->toDateTimeImmutable()
            ->unwrap();

        $this->assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        $this->assertSame('2021-01-01T00:00:00+00:00', $dateTime->format(\DateTimeInterface::ATOM));
    }

    public function testModificationTimeAsDateTime(): void
    {
        $accessTime = 1609459200; // 2021-01-01 00:00:00
        $modificationTime = 1609545600; // 2021-01-02 00:00:00

        $fileTimes = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($accessTime),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($modificationTime),
            )->unwrap());

        $dateTime = $fileTimes
            ->modified()
            ->unwrap()
            ->toDateTimeImmutable()
            ->unwrap();

        $this->assertInstanceOf(\DateTimeImmutable::class, $dateTime);
        $this->assertSame('2021-01-02T00:00:00+00:00', $dateTime->format(\DateTimeInterface::ATOM));
    }

    public function testEqualityComparison(): void
    {
        $time1 = 1609459200;
        $time2 = 1609545600;

        $fileTimes1 = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time1),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time1),
            )->unwrap());

        $fileTimes2 = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time1),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time1),
            )->unwrap());

        $fileTimes3 = FileTimes::new()
            ->withAccessed(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time2),
            )->unwrap())
            ->withModified(SystemTime::fromDateTimeImmutable(
                (new \DateTimeImmutable())->setTimestamp($time2),
            )->unwrap());

        $this->assertEquals($fileTimes1->accessed(), $fileTimes2->accessed());
        $this->assertEquals($fileTimes1->modified(), $fileTimes2->modified());

        $this->assertNotEquals($fileTimes1->accessed(), $fileTimes3->accessed());
    }
}
