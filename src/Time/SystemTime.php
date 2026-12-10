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
 * Instant at or after the Unix epoch, in seconds and nanoseconds.
 *
 * @psalm-immutable
 */
final readonly class SystemTime
{
    private const int NANOS_PER_SECOND = 1_000_000_000;
    private const int NANOS_PER_MICRO = 1_000;

    private int $seconds;
    private int $nanos;

    private function __construct(int $seconds, int $nanos)
    {
        $this->seconds = $seconds;
        $this->nanos = $nanos;
    }

    /**
     * @param int<0, max> $timestamp
     * @psalm-pure
     */
    public static function fromTimestamp(int $timestamp): self
    {
        return new self($timestamp, 0);
    }

    /**
     * Whole microseconds, from gettimeofday(): the last three digits of nanos() are 0.
     *
     * @psalm-suppress ImpureFunctionCall
     */
    public static function now(): self
    {
        ['sec' => $seconds, 'usec' => $micros] = \gettimeofday();

        return new self($seconds, $micros * self::NANOS_PER_MICRO);
    }

    /** @psalm-pure */
    public static function unixEpoch(): self
    {
        return new self(0, 0);
    }

    /** @psalm-pure */
    public static function max(): self
    {
        return new self(\PHP_INT_MAX, self::NANOS_PER_SECOND - 1);
    }

    /** @return Result<SystemTime, TimeBeforeUnixEpoch> */
    public static function fromDateTimeImmutable(\DateTimeImmutable $datetime): Result
    {
        $timestamp = (int) $datetime->format('U');

        if ($timestamp < 0) {
            return Result::err(new TimeBeforeUnixEpoch('DateTimeImmutable represents a time before Unix epoch'));
        }

        $microseconds = (int) $datetime->format('u');
        $nanos = $microseconds * self::NANOS_PER_MICRO;

        return Result::ok(new self($timestamp, $nanos));
    }

    public function seconds(): int
    {
        return $this->seconds;
    }

    public function nanos(): int
    {
        return $this->nanos;
    }

    /**
     * TimeOverflow when the gap exceeds the range of Time\Duration, about 292 years.
     *
     * @return Result<Duration, TimeReversal|TimeOverflow>
     */
    public function durationSince(self $earlier): Result
    {
        if ($this->lt($earlier)) {
            return Result::err(new TimeReversal('Second time is later than self'));
        }

        $nanos = $this->nanos - $earlier->nanos;
        $borrow = $nanos < 0 ? 1 : 0;

        try {
            return Result::ok(Duration::fromSeconds(
                $this->seconds - $earlier->seconds - $borrow,
                $nanos + $borrow * self::NANOS_PER_SECOND,
            ));
        } catch (TimeException $e) {
            return Result::err(new TimeOverflow($e->getMessage(), 0, $e));
        }
    }

    /**
     * SystemTime::now()->durationSince($this).
     *
     * @return Result<Duration, TimeReversal|TimeOverflow>
     */
    public function elapsed(): Result
    {
        return self::now()->durationSince($this);
    }

    /**
     * A negative duration moves the time backwards.
     *
     * @return Result<self, TimeOverflow|TimeUnderflow>
     */
    public function add(Duration $duration): Result
    {
        return $this->shift($duration, 1);
    }

    /**
     * A negative duration moves the time forwards.
     *
     * @return Result<SystemTime, TimeOverflow|TimeUnderflow>
     */
    public function sub(Duration $duration): Result
    {
        return $this->shift($duration, -1);
    }

    public function eq(self $other): bool
    {
        return $this->seconds === $other->seconds && $this->nanos === $other->nanos;
    }

    public function lt(self $other): bool
    {
        return $this->seconds < $other->seconds ||
            ($this->seconds === $other->seconds && $this->nanos < $other->nanos);
    }

    public function le(self $other): bool
    {
        return $this->lt($other) || $this->eq($other);
    }

    public function gt(self $other): bool
    {
        return $this->seconds > $other->seconds ||
            ($this->seconds === $other->seconds && $this->nanos > $other->nanos);
    }

    public function ge(self $other): bool
    {
        return $this->gt($other) || $this->eq($other);
    }

    /** @return Result<\DateTimeImmutable, DateTimeConversionFailed> */
    public function toDateTimeImmutable(): Result
    {
        $microseconds = \intdiv($this->nanos, 1000);

        $datetime = \DateTimeImmutable::createFromFormat('U.u', \sprintf('%d.%06d', $this->seconds, $microseconds));

        return match (true) {
            $datetime === false => Result::err(new DateTimeConversionFailed('Failed to create DateTimeImmutable from SystemTime')),
            default => Result::ok($datetime),
        };
    }

    /**
     * @param 1|-1 $direction
     * @return Result<self, TimeOverflow|TimeUnderflow>
     */
    private function shift(Duration $duration, int $direction): Result
    {
        $sign = $duration->negative ? -$direction : $direction;
        $nanos = $this->nanos + $sign * $duration->nanoseconds;
        $carry = match (true) {
            $nanos >= self::NANOS_PER_SECOND => 1,
            $nanos < 0 => -1,
            default => 0,
        };
        $delta = $sign * $duration->seconds + $carry;

        return match (true) {
            self::overflowsOnAddition($this->seconds, $delta) => Result::err(new TimeOverflow('Overflow on addition')),
            $this->seconds + $delta < 0 => Result::err(new TimeUnderflow('Result time would be before the Unix epoch')),
            default => Result::ok(new self($this->seconds + $delta, $nanos - $carry * self::NANOS_PER_SECOND)),
        };
    }

    /** @psalm-pure */
    private static function overflowsOnAddition(int $a, int $b): bool
    {
        return ($b > 0 && $a > \PHP_INT_MAX - $b) || ($b < 0 && $a < \PHP_INT_MIN - $b);
    }
}
