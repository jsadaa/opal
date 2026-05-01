<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * Represents the permissions of a file or directory as a value object.
 *
 * Supports checking for readable, writable, and executable permissions.
 *
 * Uses Unix-style octal permission modes (e.g., 0644, 0755).
 *
 * This class only manages theoretical permissions (mode bits information),
 * not contextual permissions (user, mountpoint, etc.). To apply permissions
 * to the filesystem, use File::chmod() or Directory::chmod().
 *
 * @psalm-immutable
 */
final readonly class Permissions {
    private function __construct(
        private int $mode,
    ) {}

    /**
     * Construct a Permissions instance from a mode
     *
     * @param int $mode The file mode (e.g., 0644)
     * @return self A new Permissions instance
     * @psalm-pure
     */
    public static function of(int $mode = 0644): self {
        return new self($mode);
    }

    /**
     * Get the file mode
     *
     * Returns the file mode as an integer (octal representation).
     *
     * @return int The file mode
     */
    public function mode(): int
    {
        return $this->mode;
    }

    /**
     * Check if the file is writable
     *
     * Determines if the permissions indicate the file is writable, based on the write bits in the file mode.
     *
     * @return bool True if the permissions indicate writability (readonly is false), false otherwise
     */
    public function isWritable(): bool
    {
        return ($this->mode & 0222) !== 0;
    }

    /**
     * Check if the file is readable
     *
     * Determines if the permissions indicate the file is readable, based on the read bits in the file mode.
     *
     * @return bool True if the permissions indicate readability, false otherwise
     */
    public function isReadable(): bool
    {
        return ($this->mode & 0444) !== 0;
    }

    /**
     * Check if the file is executable
     *
     * Determines if the permissions indicate the file is executable, based on the execute bits in the file mode.
     *
     * @return bool True if the permissions indicate executability, false otherwise
     */
    public function isExecutable(): bool
    {
        return ($this->mode & 0111) !== 0;
    }

    /**
     * Set the file mode
     *
     * @param int $mode The new file mode
     * @return self A new Permissions instance with the modified file mode
     */
    public function withMode(int $mode): self
    {
        return new self($mode);
    }

}
