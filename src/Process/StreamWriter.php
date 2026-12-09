<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Process\Exception\StreamFlushFailed;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Result\Result;
use Opal\Type\Str;
use Opal\Type\Unit;

/** Writes go straight to the stream; flush() flushes PHP's stream buffer. */
final class StreamWriter
{
    /** @var resource */
    private $stream;
    private int $bufferSize;
    private Str $lineEnding;

    /** @param resource $stream */
    private function __construct(
        $stream,
        int $bufferSize,
        Str $lineEnding,
    ) {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
        $this->lineEnding = $lineEnding;
    }

    /** @param resource $stream */
    public static function from($stream): self
    {
        return new self(
            $stream,
            8192,
            Str::from(\PHP_EOL),
        );
    }

    /** @param int<1, max> $size 0 would make writeChunked() loop forever. */
    public function withBufferSize(int $size): self
    {
        return new self(
            $this->stream,
            $size,
            $this->lineEnding,
        );
    }

    public function withLineEnding(string | Str $ending): self
    {
        return new self(
            $this->stream,
            $this->bufferSize,
            $ending instanceof Str ? $ending : Str::from($ending),
        );
    }

    /** @return Result<int, StreamWriteFailed> */
    public function write(string | Str $data): Result
    {
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        if (\strlen($dataStr) === 0) {
            return Result::ok(0);
        }

        $written = @\fwrite($this->stream, $dataStr);

        if ($written === false) {
            return Result::err(new StreamWriteFailed());
        }

        return Result::ok($written);
    }

    /**
     * Adds the line ending.
     *
     * @return Result<int, StreamWriteFailed>
     */
    public function writeLine(string | Str $line): Result
    {
        $line = $line instanceof Str ? $line : Str::from($line);

        return $this->write($line->append($this->lineEnding));
    }

    /**
     * @param Sequence<Str>|array<string> $lines
     * @return Result<int, StreamWriteFailed>
     */
    public function writeLines(array | Sequence $lines): Result
    {
        $sequence = $lines instanceof Sequence
            ? $lines
            : Sequence::of(...\array_map(static fn($l) => Str::from($l), $lines));

        $totalWritten = 0;

        foreach ($sequence as $line) {
            $result = $this->writeLine($line);

            if ($result->isErr()) {
                return $result;
            }

            $totalWritten += $result->unwrap();
        }

        return Result::ok($totalWritten);
    }

    /**
     * Writes the buffer size at a time, until all of $data is written. On a non-blocking stream whose
     * buffer is full, waits until the reader makes room, as a blocking write would.
     *
     * @return Result<int, StreamWriteFailed>
     */
    public function writeChunked(string | Str $data): Result
    {
        $dataStr = $data instanceof Str ? $data->toString() : $data;
        $totalWritten = 0;
        $offset = 0;
        $length = \strlen($dataStr);
        $chunkSize = $this->bufferSize;
        $waited = false;

        while ($offset < $length) {
            $chunk = \substr($dataStr, $offset, $chunkSize);
            $result = $this->write($chunk);

            if ($result->isErr()) {
                return $result;
            }

            $written = $result->unwrap();

            if ($written === 0) {
                // Nothing written right after select() reported room: retrying would spin forever.
                if ($waited || !$this->waitUntilWritable()) {
                    return Result::err(new StreamWriteFailed());
                }

                $waited = true;

                continue;
            }

            $waited = false;
            $totalWritten += $written;
            $offset += $written;
        }

        return Result::ok($totalWritten);
    }

    /** @return Result<Unit, StreamFlushFailed> */
    public function flush(): Result
    {
        $result = @\fflush($this->stream);

        if ($result !== false) {
            return Result::ok(Unit::new());
        }

        return Result::err(new StreamFlushFailed());
    }

    private function waitUntilWritable(): bool
    {
        $read = null;
        $write = [$this->stream];
        $except = null;

        return @\stream_select($read, $write, $except, null) === 1;
    }
}
