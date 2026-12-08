<?php

declare(strict_types = 1);

namespace Opal\Filesystem;

/**
 * Access mode for File::open() and File::withOpen().
 */
enum OpenMode
{
    case Read;
    case ReadWrite;
}
