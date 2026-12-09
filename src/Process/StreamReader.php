<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Instant;
use Opal\Type\Str;
use Opal\Type\Unit;
use Time\Duration;

/**
 * Reads ahead: what readUntil() reads past its delimiter, or what a timeout interrupts, stays here for
 * the next read. Once you use a StreamReader, read the stream only through it.
 */
final class StreamReader
{
    /** @var resource */
    private $stream;
    private int $bufferSize;
    private string $pending = '';

    /** @param resource $stream */
    private function __construct($stream, int $bufferSize)
    {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
    }

    /**
     * @param resource $stream
     * @param int<1, max> $bufferSize
     */
    public static function from($stream, int $bufferSize = 8192): self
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
        if ($this->pending !== '') {
            return Result::ok(Str::from($this->take($this->bufferSize)));
        }

        \stream_set_blocking($this->stream, false);

        $data = \fread($this->stream, $this->bufferSize);

        if ($data === false) {
            return Result::err(new StreamReadFailed());
        }

        return Result::ok(Str::from($data));
    }

    /**
     * Until the end of the stream.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout>
     */
    public function readAll(Duration $timeout): Result
    {
        $start = Instant::now();

        \stream_set_blocking($this->stream, false);

        while (!\feof($this->stream)) {
            if ($start->elapsed() >= $timeout) {
                return Result::err(new ProcessTimeout('Read timeout exceeded'));
            }

            $filled = $this->fill();

            if ($filled->isErr()) {
                return Result::err($filled->unwrapErr());
            }
        }

        return Result::ok(Str::from($this->take(\strlen($this->pending))));
    }

    /**
     * Delimiter included; what was read if the stream ends first.
     *
     * @return Result<Str, StreamReadFailed|ProcessTimeout>
     */
    public function readUntil(string | Str $delimiter, Duration $timeout): Result
    {
        $delimiter = $delimiter instanceof Str ? $delimiter->toString() : $delimiter;
        $start = Instant::now();
        $searchFrom = 0;

        \stream_set_blocking($this->stream, false);

        while (true) {
            $position = \strpos($this->pending, $delimiter, $searchFrom);

            if ($position !== false) {
                return Result::ok(Str::from($this->take($position + \strlen($delimiter))));
            }

            if (\feof($this->stream)) {
                return Result::ok(Str::from($this->take(\strlen($this->pending))));
            }

            if ($start->elapsed() >= $timeout) {
                return Result::err(new ProcessTimeout('Read timeout exceeded'));
            }

            // A delimiter cut by a read starts within its own length, minus one byte, from the end.
            $searchFrom = \max(0, \strlen($this->pending) - \strlen($delimiter) + 1);
            $filled = $this->fill();

            if ($filled->isErr()) {
                return Result::err($filled->unwrapErr());
            }
        }
    }

    public function isEof(): bool
    {
        return $this->pending === '' && \feof($this->stream);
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

    /**
     * Waits up to 50 ms for data and appends it to the pending bytes.
     *
     * @return Result<Unit, StreamReadFailed>
     */
    private function fill(): Result
    {
        $read = [$this->stream];
        $write = null;
        $except = null;
        $changed = @\stream_select($read, $write, $except, 0, 50000);

        if ($changed !== false && $changed > 0) {
            $data = \fread($this->stream, $this->bufferSize);

            if ($data === false) {
                return Result::err(new StreamReadFailed());
            }

            $this->pending .= $data;
        }

        return Result::ok(Unit::new());
    }

    private function take(int $length): string
    {
        $taken = \substr($this->pending, 0, $length);
        $this->pending = \substr($this->pending, $length);

        return $taken;
    }
}
