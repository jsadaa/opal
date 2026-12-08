<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\Exception\TimeUnderflow;
use Opal\Time\SystemTime;
use Opal\Type\Str;
use Time\Duration;

final class StreamReader
{
    /** @var resource */
    private $stream;
    private int $bufferSize;

    /** @param resource $stream */
    private function __construct($stream, int $bufferSize)
    {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
    }

    /** @param resource $stream */
    public static function of($stream, int $bufferSize = 8192): self
    {
        return new self($stream, $bufferSize);
    }

    /**
     * Up to the buffer size, without waiting.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readAvailable(): Result
    {
        \stream_set_blocking($this->stream, false);

        $data = \fread($this->stream, $this->bufferSize);

        if ($data === false) {
            return Result::err(new StreamReadFailed());
        }

        return Result::ok(Str::of($data));
    }

    /**
     * Until the end of the stream.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow|TimeUnderflow>
     */
    public function readAll(Duration $timeout): Result
    {
        $deadline = SystemTime::now()->add($timeout);

        if ($deadline->isErr()) {
            return Result::err($deadline->unwrapErr());
        }

        $result = '';

        \stream_set_blocking($this->stream, false);

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                return Result::err(new ProcessTimeout('Read timeout exceeded'));
            }

            if (\feof($this->stream)) {
                break;
            }

            $read = [$this->stream];
            $write = null;
            $except = null;
            $changed = @\stream_select($read, $write, $except, 0, 50000); // 50ms

            if ($changed !== false && $changed > 0) {
                $data = \fread($this->stream, $this->bufferSize);

                if ($data === false) {
                    return Result::err(new StreamReadFailed());
                }

                $result .= $data;
            }
        }

        return Result::ok(Str::of($result));
    }

    /**
     * Delimiter included; what was read if the stream ends first.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow|TimeUnderflow>
     */
    public function readUntil(string | Str $delimiter, Duration $timeout): Result
    {
        $delimiter = $delimiter instanceof Str ? $delimiter->toString() : $delimiter;
        $deadline = SystemTime::now()->add($timeout);

        if ($deadline->isErr()) {
            return Result::err($deadline->unwrapErr());
        }

        $result = '';

        \stream_set_blocking($this->stream, false);

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                return Result::err(new ProcessTimeout('Read timeout exceeded'));
            }

            $read = [$this->stream];
            $write = null;
            $except = null;
            $changed = @\stream_select($read, $write, $except, 0, 50000); // 50ms

            if ($changed !== false && $changed > 0) {
                $char = \fgetc($this->stream);

                if ($char === false) {
                    if (\feof($this->stream)) {
                        break;
                    }

                    continue;
                }

                $result .= $char;

                if (\str_ends_with($result, $delimiter)) {
                    break;
                }
            }
        }

        return Result::ok(Str::of($result));
    }

    public function isEof(): bool
    {
        return \feof($this->stream);
    }

    public function close(): void
    {
        /**
         * @psalm-suppress RedundantConditionGivenDocblockType
         * @psalm-suppress InvalidPropertyAssignmentValue
         */
        if (\is_resource($this->stream)) {
            \fclose($this->stream);
        }
    }
}
