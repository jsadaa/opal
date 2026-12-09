<?php

declare(strict_types = 1);

namespace Opal\Internal;

/**
 * Renaming or removing an entry needs write access to the directory that holds it, not to the entry.
 * File and Directory use it to tell PermissionDenied from other failures.
 *
 * @internal
 */
final class ParentDirectory
{
    /** False when the directory is missing: that is no permission problem. */
    public static function deniesWrite(string $path): bool
    {
        $parent = \dirname($path);

        return \is_dir($parent) && !\is_writable($parent);
    }
}
