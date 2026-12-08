<?php

declare(strict_types = 1);

namespace Opal\Time;

use Opal\Result\Result;
use Opal\Time\Exception\DateTimeConversionFailed;
use Opal\Time\Exception\TimeBeforeUnixEpoch;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\Exception\TimeReversal;
use Opal\Time\Exception\TimeUnderflow;
use Time\Duration;
use Time\TimeException;

/**
 * An immutable representation of a system time, representing a specific moment in time.
 *
 * SystemTime represents time as seconds since the Unix epoch (1970-01-01 00:00:00 UTC)
 * with nanosecond precision. It provides methods for time arithmetic, comparisons,
 * and conversions to/from PHP's DateTimeImmutable.
 *
 * @psalm-immutable
 */
final readonly class SystemTime {
    private const int NANOS_PER_SECOND = 1_000_000_000;
    private const int NANOS_PER_MICRO = 1_000;

    private int $seconds;
    private int $nanos;

    private function __construct(int $seconds, int $nanos) {
        $this->seconds = $seconds;
        $this->nanos = $nanos;
    }

    /**
     * Creates a new SystemTime instance from a Unix timestamp.
     *
     * The timestamp represents seconds since the Unix epoch (1970-01-01 00:00:00 UTC).
     *
     * @param int<0, max> $timestamp The Unix timestamp in seconds
     * @return self The SystemTime instance
     * @psalm-pure
     */
    public static function ofTimestamp(int $timestamp): self
    {
        return new self($timestamp, 0);
    }

    /**
     * Creates a new SystemTime instance representing the current system time.
     *
     * Uses PHP's microtime() to get the current time. PHP only provides
     * microsecond precision, so the last 3 digits of nanosecond precision
     * are always zero.
     *
     * @return self The current system time
     * @psalm-pure
     * @psalm-suppress ImpureFunctionCall
     */
    public static function now(): self {
        $microtime = \microtime(true);
        $seconds = (int)$microtime;
        $fractional = $microtime - (float)$seconds;
        $nanos = (int)($fractional * (float)self::NANOS_PER_SECOND);

        return new self($seconds, $nanos);
    }

    /**
     * Creates a new SystemTime instance representing the Unix epoch.
     *
     * The Unix epoch is 1970-01-01 00:00:00 UTC, which is timestamp 0.
     *
     * @return self The Unix epoch time (timestamp 0)
     * @psalm-pure
     */
    public static function unixEpoch(): self {
        return new self(0, 0);
    }

    /**
     * Returns a SystemTime representing the maximum possible value.
     *
     * @return self The maximum system time
     * @psalm-pure
     */
    public static function max(): self
    {
        return new self(\PHP_INT_MAX, self::NANOS_PER_SECOND - 1);
    }

    /**
     * Creates a SystemTime from a PHP DateTimeImmutable object.
     *
     * The underlying time must be at or after the Unix epoch (1970-01-01 00:00:00 UTC).
     *
     * @param \DateTimeImmutable $datetime The DateTimeImmutable to convert
     * @return Result<SystemTime, TimeBeforeUnixEpoch> The SystemTime or an error if before Unix epoch
     */
    public static function ofDateTimeImmutable(\DateTimeImmutable $datetime): Result
    {
        $timestamp = (int)$datetime->format('U');

        if ($timestamp < 0) {
            /** @var Result<SystemTime, TimeBeforeUnixEpoch> */
            return Result::err(new TimeBeforeUnixEpoch('DateTimeImmutable represents a time before Unix epoch'));
        }

        $microseconds = (int)$datetime->format('u');
        $nanos = $microseconds * self::NANOS_PER_MICRO;

        /** @var Result<SystemTime, TimeBeforeUnixEpoch> */
        return Result::ok(new self($timestamp, $nanos));
    }

    /**
     * Gets the seconds component of this time (seconds since Unix epoch).
     *
     * @return int The seconds since Unix epoch
     */
    public function seconds(): int
    {
        return $this->seconds;
    }

    /**
     * Gets the nanoseconds component of this time (the fractional part of the second).
     *
     * @return int The nanoseconds part (always less than 1 billion)
     */
    public function nanos(): int
    {
        return $this->nanos;
    }

    /**
     * Calculates the duration between this time and an earlier time.
     *
     * @param SystemTime $earlier The earlier time
     * @return Result<Duration, TimeReversal|TimeOverflow> TimeOverflow when the gap exceeds the range of Time\Duration (about 292 years)
     */
    public function durationSince(self $earlier): Result
    {
        if ($this->lt($earlier)) {
            /** @var Result<Duration, TimeReversal|TimeOverflow> */
            return Result::err(new TimeReversal('Second time is later than self'));
        }

        $seconds = $this->seconds - $earlier->seconds;
        $nanos = $this->nanos - $earlier->nanos;

        if ($nanos < 0) {
            $seconds--;
            $nanos += self::NANOS_PER_SECOND;
        }

        try {
            /** @var Result<Duration, TimeReversal|TimeOverflow> */
            return Result::ok(Duration::fromSeconds($seconds, $nanos));
        } catch (TimeException $e) {
            /** @var Result<Duration, TimeReversal|TimeOverflow> */
            return Result::err(new TimeOverflow($e->getMessage(), 0, $e));
        }
    }

    /**
     * Returns the duration between the current time and this time.
     *
     * @return Result<Duration, TimeReversal|TimeOverflow> The duration since this time
     */
    public function elapsed(): Result
    {
        return self::now()->durationSince($this);
    }

    /**
     * Adds a duration to this SystemTime. A negative duration moves the time backwards.
     *
     * @param Duration $duration The duration to add
     * @return Result<self, TimeOverflow|TimeUnderflow> A Result containing the new SystemTime or an error
     */
    public function add(Duration $duration): Result
    {
        return $this->shift($duration, 1);
    }

    /**
     * Subtracts a duration from this SystemTime. A negative duration moves the time forwards.
     *
     * @param Duration $duration The duration to subtract
     * @return Result<SystemTime, TimeOverflow|TimeUnderflow> The new SystemTime or an error
     */
    public function sub(Duration $duration): Result
    {
        return $this->shift($duration, -1);
    }

    /**
     * Checks if this time is equal to another time.
     *
     * @param SystemTime $other The other time to compare with
     * @return bool True if the times are equal
     */
    public function eq(self $other): bool
    {
        return $this->seconds === $other->seconds && $this->nanos === $other->nanos;
    }

    /**
     * Checks if this time is less than (earlier than) another time.
     *
     * @param SystemTime $other The other time to compare with
     * @return bool True if this time is earlier
     */
    public function lt(self $other): bool
    {
        return $this->seconds < $other->seconds ||
            ($this->seconds === $other->seconds && $this->nanos < $other->nanos);
    }

    /**
     * Checks if this time is less than or equal to another time.
     *
     * @param SystemTime $other The other time to compare with
     * @return bool True if this time is earlier or equal
     */
    public function le(self $other): bool
    {
        return $this->lt($other) || $this->eq($other);
    }

    /**
     * Checks if this time is greater than (later than) another time.
     *
     * @param SystemTime $other The other time to compare with
     * @return bool True if this time is later
     */
    public function gt(self $other): bool
    {
        return $this->seconds > $other->seconds ||
            ($this->seconds === $other->seconds && $this->nanos > $other->nanos);
    }

    /**
     * Checks if this time is greater than or equal to another time.
     *
     * @param SystemTime $other The other time to compare with
     * @return bool True if this time is later or equal
     */
    public function ge(self $other): bool
    {
        return $this->gt($other) || $this->eq($other);
    }

    /**
     * Converts this SystemTime to a PHP DateTimeImmutable object.
     *
     * @return Result<\DateTimeImmutable, DateTimeConversionFailed> The DateTimeImmutable representation
     */
    public function toDateTimeImmutable(): Result
    {
        $microseconds = \intdiv($this->nanos, 1000);

        $datetime = \DateTimeImmutable::createFromFormat('U.u', \sprintf('%d.%06d', $this->seconds, $microseconds));

        if ($datetime === false) {
            /** @var Result<\DateTimeImmutable, DateTimeConversionFailed> */
            return Result::err(new DateTimeConversionFailed('Failed to create DateTimeImmutable from SystemTime'));
        }

        /** @var Result<\DateTimeImmutable, DateTimeConversionFailed> */
        return Result::ok($datetime);
    }

    /**
     * @param 1|-1 $direction
     * @return Result<self, TimeOverflow|TimeUnderflow>
     */
    private function shift(Duration $duration, int $direction): Result
    {
        $sign = $duration->negative ? -$direction : $direction;
        $nanos = $this->nanos + $sign * $duration->nanoseconds;
        $carry = 0;

        if ($nanos >= self::NANOS_PER_SECOND) {
            $nanos -= self::NANOS_PER_SECOND;
            $carry = 1;
        } elseif ($nanos < 0) {
            $nanos += self::NANOS_PER_SECOND;
            $carry = -1;
        }

        $seconds = self::checkedAdd($this->seconds, $sign * $duration->seconds + $carry);

        if ($seconds->isErr()) {
            /** @var Result<self, TimeOverflow|TimeUnderflow> */
            return $seconds;
        }

        if ($seconds->unwrap() < 0) {
            /** @var Result<self, TimeOverflow|TimeUnderflow> */
            return Result::err(new TimeUnderflow('Result time would be before the Unix epoch'));
        }

        /** @var Result<self, TimeOverflow|TimeUnderflow> */
        return Result::ok(new self($seconds->unwrap(), $nanos));
    }

    /**
     * @return Result<int, TimeOverflow>
     * @psalm-pure
     * @psalm-suppress ImpureMethodCall
     */
    private static function checkedAdd(int $a, int $b): Result
    {
        if (($b > 0 && $a > \PHP_INT_MAX - $b) || ($b < 0 && $a < \PHP_INT_MIN - $b)) {
            /** @var Result<int, TimeOverflow> */
            return Result::err(new TimeOverflow('Overflow on addition'));
        }

        /** @var Result<int, TimeOverflow> */
        return Result::ok($a + $b);
    }
}
