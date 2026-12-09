<?php

declare(strict_types = 1);

namespace Opal\Tests\Process;

/** Every read fails, while stream_select() sees the stream as readable through a real file. */
final class FailingReadStream
{
    /** @var resource|null */
    public $context;

    /** @var resource|false */
    private $selectable;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $this->selectable = \tmpfile();

        return $this->selectable !== false;
    }

    public function stream_read(int $count): false
    {
        return false;
    }

    public function stream_eof(): bool
    {
        return false;
    }

    /** @return resource|false */
    public function stream_cast(int $castAs)
    {
        return $this->selectable;
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return true;
    }
}
