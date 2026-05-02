<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Duration;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\SystemTime;
use Opal\Type\Str;

/**
 * Non-blocking stream reader with timeout support.
 */
final class StreamReader
{
    /** @var resource */
    private $stream;
    private int $bufferSize;

    /**
     * @param resource $stream
     */
    private function __construct($stream, int $bufferSize)
    {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
    }

    /**
     * @param resource $stream
     */
    public static function of($stream, int $bufferSize = 8192): self
    {
        return new self($stream, $bufferSize);
    }

    /**
     * Reads all available data without blocking.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readAvailable(): Result
    {
        \stream_set_blocking($this->stream, false);

        $data = \fread($this->stream, $this->bufferSize);

        if ($data === false) {
            /** @var Result<Str, StreamReadFailed> */
            return Result::err(new StreamReadFailed());
        }

        /** @var Result<Str, StreamReadFailed> */
        return Result::ok(Str::of($data));
    }

    /**
     * Reads until EOF or timeout using stream_select for efficiency.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow>
     */
    public function readAll(Duration $timeout): Result
    {
        $deadline = SystemTime::now()->add($timeout);

        if ($deadline->isErr()) {
            /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
            return $deadline;
        }

        $result = '';

        \stream_set_blocking($this->stream, false);

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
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
                    /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
                    return Result::err(new StreamReadFailed());
                }

                $result .= $data;
            }
        }

        /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
        return Result::ok(Str::of($result));
    }

    /**
     * Reads until a delimiter is found or timeout.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow>
     */
    public function readUntil(string | Str $delimiter, Duration $timeout): Result
    {
        $delimiter = $delimiter instanceof Str ? $delimiter->toString() : $delimiter;
        $deadline = SystemTime::now()->add($timeout);

        if ($deadline->isErr()) {
            /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
            return $deadline;
        }

        $result = '';

        \stream_set_blocking($this->stream, false);

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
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

        /** @var Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow> */
        return Result::ok(Str::of($result));
    }

    /**
     * Checks if the stream has reached EOF.
     */
    public function isEof(): bool
    {
        return \feof($this->stream);
    }

    /**
     * Closes the stream.
     */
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
