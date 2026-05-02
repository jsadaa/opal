<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Process\Exception\StreamFlushFailed;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * Buffered stream writer. Flushing is explicit via `flush()`.
 */
final class StreamWriter
{
    /** @var resource */
    private $stream;
    private int $bufferSize;
    private Str $lineEnding;

    /**
     * @param resource $stream
     */
    private function __construct(
        $stream,
        int $bufferSize,
        Str $lineEnding,
    ) {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
        $this->lineEnding = $lineEnding;
    }

    /**
     * @param resource $stream
     */
    public static function of($stream): self
    {
        return new self(
            $stream,
            8192,
            Str::of(\PHP_EOL),
        );
    }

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
            $ending instanceof Str ? $ending : Str::of($ending),
        );
    }

    /**
     * Writes data to the stream.
     *
     * @return Result<int, StreamWriteFailed>
     */
    public function write(string | Str $data): Result
    {
        $dataStr = $data instanceof Str ? $data->toString() : $data;

        if (\strlen($dataStr) === 0) {
            /** @var Result<int, StreamWriteFailed> */
            return Result::ok(0);
        }

        $written = @\fwrite($this->stream, $dataStr);

        if ($written === false) {
            /** @var Result<int, StreamWriteFailed> */
            return Result::err(new StreamWriteFailed());
        }

        /** @var Result<int, StreamWriteFailed> */
        return Result::ok($written);
    }

    /**
     * Writes a line to the stream (appends line ending).
     *
     * @return Result<int, StreamWriteFailed>
     */
    public function writeLine(string | Str $line): Result
    {
        $line = $line instanceof Str ? $line : Str::of($line);

        return $this->write($line->append($this->lineEnding));
    }

    /**
     * Writes multiple lines to the stream.
     *
     * @param Sequence<Str>|array<string> $lines
     * @return Result<int, StreamWriteFailed>
     */
    public function writeLines($lines): Result
    {
        $sequence = $lines instanceof Sequence
            ? $lines
            : Sequence::of(...\array_map(static fn($l) => Str::of($l), $lines));

        $totalWritten = 0;

        foreach ($sequence as $line) {
            $result = $this->writeLine($line);

            if ($result->isErr()) {
                /** @var Result<int, StreamWriteFailed> */
                return $result;
            }

            $totalWritten += $result->unwrap();
        }

        /** @var Result<int, StreamWriteFailed> */
        return Result::ok($totalWritten);
    }

    /**
     * Writes data in chunks to avoid memory issues with large data.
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

        while ($offset < $length) {
            $chunk = \substr($dataStr, $offset, $chunkSize);
            $result = $this->write($chunk);

            if ($result->isErr()) {
                /** @var Result<int, StreamWriteFailed> */
                return $result;
            }

            $written = $result->unwrap();
            $totalWritten += $written;
            $offset += $written;
        }

        /** @var Result<int, StreamWriteFailed> */
        return Result::ok($totalWritten);
    }

    /**
     * Flushes the stream buffer.
     *
     * @return Result<null, StreamFlushFailed>
     */
    public function flush(): Result
    {
        $result = @\fflush($this->stream);

        if ($result !== false) {
            /** @var Result<null, StreamFlushFailed> */
            return Result::ok(null);
        }

        /** @var Result<null, StreamFlushFailed> */
        return Result::err(new StreamFlushFailed());
    }
}
