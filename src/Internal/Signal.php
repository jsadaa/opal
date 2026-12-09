<?php

declare(strict_types = 1);

namespace Opal\Internal;

/**
 * The same numbers on Linux and macOS. PHP's SIG* constants only exist with ext-pcntl.
 *
 * @internal
 */
final class Signal
{
    public const int TERM = 15;
    public const int KILL = 9;
}
