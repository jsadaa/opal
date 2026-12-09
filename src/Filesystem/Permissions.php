<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * Mode bits (0644, 0755) with no I/O: apply them with File::chmod(), Directory::chmod() or File::setPermissions().
 *
 * @psalm-immutable
 */
final readonly class Permissions
{
    private function __construct(
        private int $mode,
    ) {}

    /** @psalm-pure */
    public static function from(int $mode = 0644): self
    {
        return new self($mode);
    }

    public function mode(): int
    {
        return $this->mode;
    }

    /** True if any of the owner, group or other write bits is set. */
    public function isWritable(): bool
    {
        return ($this->mode & 0222) !== 0;
    }

    /** True if any of the owner, group or other read bits is set. */
    public function isReadable(): bool
    {
        return ($this->mode & 0444) !== 0;
    }

    /** True if any of the owner, group or other execute bits is set. */
    public function isExecutable(): bool
    {
        return ($this->mode & 0111) !== 0;
    }

    public function withMode(int $mode): self
    {
        return new self($mode);
    }
}
