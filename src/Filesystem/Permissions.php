<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * Represents the permissions of a file or directory as a value object.
 *
 * This class provides a type-safe way to create and inspect file permission mode bits.
 * It supports checking for readable, writable, and executable permissions.
 *
 * The class uses Unix-style octal permission modes (e.g., 0644, 0755).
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
     * Create a new Permissions instance
     *
     * This factory method creates a Permissions object with specified mode.
     * The mode is an octal number representing Unix-style permissions.
     *
     * @param int $mode The file mode (e.g., 0644)
     * @return self A new Permissions instance
     * @psalm-pure
     */
    public static function create(int $mode = 0644): self {
        return new self($mode);
    }

    /**
     * Get the file mode
     *
     * Returns the file mode as an integer (octal representation).
     * This is the underlying Unix-style permission mode.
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
     * Determines if the permissions indicate the file is writable.
     * This is based on the write bits in the file mode.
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
     * Determines if the permissions indicate the file is readable.
     * This is based on the read bits in the file mode.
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
     * Determines if the permissions indicate the file is executable.
     * This is based on the execute bits in the file mode.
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
     * Returns a new Permissions instance with the specified file mode,
     *
     * @param int $mode The new file mode
     * @return self A new Permissions instance with the modified file mode
     */
    public function setMode(int $mode): self
    {
        return new self($mode);
    }

}
