<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

use Opal\Option\Option;
use Opal\Time\SystemTime;

/**
 * Timestamps for File::setTimes(), which leaves the unset ones unchanged.
 *
 * @psalm-immutable
 */
final readonly class FileTimes
{
    /** @var Option<SystemTime> */
    private Option $accessed;

    /** @var Option<SystemTime> */
    private Option $modified;

    /**
     * @param Option<SystemTime> $accessed
     * @param Option<SystemTime> $modified
     */
    private function __construct(
        Option $accessed,
        Option $modified,
    ) {
        $this->accessed = $accessed;
        $this->modified = $modified;
    }

    /**
     * No time set: File::setTimes() then changes nothing.
     *
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self(Option::none(), Option::none());
    }

    public function withAccessed(SystemTime $time): self
    {
        return new self(Option::some($time), $this->modified);
    }

    public function withModified(SystemTime $time): self
    {
        return new self($this->accessed, Option::some($time));
    }

    /** @return Option<SystemTime> */
    public function accessed(): Option
    {
        return $this->accessed;
    }

    /** @return Option<SystemTime> */
    public function modified(): Option
    {
        return $this->modified;
    }
}
