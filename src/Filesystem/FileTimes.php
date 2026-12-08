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

    /** @var Option<SystemTime> */
    private Option $created;

    /**
     * @param Option<SystemTime> $accessed
     * @param Option<SystemTime> $modified
     * @param Option<SystemTime> $created
     */
    private function __construct(
        Option $accessed,
        Option $modified,
        Option $created,
    ) {
        $this->accessed = $accessed;
        $this->modified = $modified;
        $this->created = $created;
    }

    /**
     * No time set: File::setTimes() then changes nothing.
     *
     * @psalm-pure
     */
    public static function new(): self
    {
        return new self(Option::none(), Option::none(), Option::none());
    }

    public function withAccessed(SystemTime $time): self
    {
        return new self(Option::some($time), $this->modified, $this->created);
    }

    public function withModified(SystemTime $time): self
    {
        return new self($this->accessed, Option::some($time), $this->created);
    }

    /** Stored, but File::setTimes() ignores it: PHP cannot set a creation time. */
    public function withCreated(SystemTime $time): self
    {
        return new self($this->accessed, $this->modified, Option::some($time));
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

    /** @return Option<SystemTime> */
    public function created(): Option
    {
        return $this->created;
    }
}
