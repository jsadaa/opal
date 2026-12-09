<?php

declare(strict_types = 1);

namespace Opal\Time;

use Time\Duration;

/**
 * Reading of the monotonic clock, in nanoseconds. Meaningless outside the current process.
 *
 * @psalm-immutable
 */
final readonly class Instant
{
    private int $nanos;

    private function __construct(int $nanos)
    {
        $this->nanos = $nanos;
    }

    /** @psalm-suppress ImpureFunctionCall */
    public static function now(): self
    {
        $nanos = \hrtime(true);

        // hrtime() gives a float only on 32-bit builds and false without a monotonic clock: neither on supported platforms.
        \assert(\is_int($nanos));

        return new self($nanos);
    }

    /** Zero if $earlier is later. */
    public function durationSince(self $earlier): Duration
    {
        return Duration::fromNanoseconds(\max(0, $this->nanos - $earlier->nanos));
    }

    public function elapsed(): Duration
    {
        return self::now()->durationSince($this);
    }

    public function eq(self $other): bool
    {
        return $this->nanos === $other->nanos;
    }

    public function lt(self $other): bool
    {
        return $this->nanos < $other->nanos;
    }

    public function le(self $other): bool
    {
        return $this->nanos <= $other->nanos;
    }

    public function gt(self $other): bool
    {
        return $this->nanos > $other->nanos;
    }

    public function ge(self $other): bool
    {
        return $this->nanos >= $other->nanos;
    }
}
