<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Collection\Sequence;
use Opal\Process\Exception\StreamFlushFailed;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Result\Result;
use Opal\Type\Str;

/**
 * Stream writer with buffering and flush control.
 */
final class StreamWriter
{
    /** @var resource */
    private $stream;
    private int $bufferSize;
    private bool $autoFlush;
    private Str $lineEnding;

    /**
     * @param resource $stream
     */
    private function __construct(
        $stream,
        int $bufferSize,
        bool $autoFlush,
        Str $lineEnding,
    ) {
        $this->stream = $stream;
        $this->bufferSize = $bufferSize;
        $this->autoFlush = $autoFlush;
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
            false,
            Str::of(\PHP_EOL),
        );
    }

    /**
     * Creates a writer with automatic flushing after each write.
     *
     * @param resource $stream
     */
    public static function createAutoFlushing($stream): self
    {
        return new self(
            $stream,
            8192,
            true,
            Str::of(\PHP_EOL),
        );
    }

    public function withBufferSize(int $size): self
    {
        return new self(
            $this->stream,
            $size,
            $this->autoFlush,
            $this->lineEnding,
        );
    }

    public function withLineEnding(string | Str $ending): self
    {
        return new self(
            $this->stream,
            $this->bufferSize,
            $this->autoFlush,
            \is_string($ending) ? Str::of($ending) : $ending,
        );
    }

    public function withAutoFlush(): self
    {
        return new self(
            $this->stream,
            $this->bufferSize,
            true,
            $this->lineEnding,
        );
    }

    public function withoutAutoFlush(): self
    {
        return new self(
            $this->stream,
            $this->bufferSize,
            false,
            $this->lineEnding,
        );
    }

    /**
     * Writes data to the stream.
     *
     * @return Result<int, StreamWriteFailed>
     */
    public function write(string | Str $data): Result
    {
        $dataStr = \is_string($data) ? $data : $data->toString();

        if (\strlen($dataStr) === 0) {
            /** @var Result<int, StreamWriteFailed> */
            return Result::ok(0);
        }

        $written = @\fwrite($this->stream, $dataStr);

        if ($written === false) {
            /** @var Result<int, StreamWriteFailed> */
            return Result::err(new StreamWriteFailed());
        }

        if ($this->autoFlush) {
            $this->flush();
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
        $line = \is_string($line) ? Str::of($line) : $line;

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

        foreach ($sequence->iter() as $line) {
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
        $dataStr = \is_string($data) ? $data : $data->toString();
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
