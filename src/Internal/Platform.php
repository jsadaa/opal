<?php

declare(strict_types = 1);

namespace Opal\Internal;

/**
 * @internal
 */
final class Platform
{
    public static function ensureUnix(): void
    {
        if (\PHP_OS_FAMILY === 'Windows') {
            throw new \RuntimeException(
                'Opal does not support Windows. See README.md for supported platforms.',
            );
        }
    }
}
