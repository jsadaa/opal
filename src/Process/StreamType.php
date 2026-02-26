<?php

declare(strict_types = 1);

namespace Opal\Process;

enum StreamType
{
    case PIPE;
    case FILE;
    case RESOURCE;
    case INHERIT;
    case NULL;
}
