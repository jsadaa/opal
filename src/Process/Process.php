<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Internal\Signal;
use Opal\Option\Option;
use Opal\Process\Exception\ProcessNotStarted;
use Opal\Process\Exception\ProcessSignalFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamFlushFailed;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Process\Exception\StreamWriteFailed;
use Opal\Result\Result;
use Opal\Time\Instant;
use Opal\Type\Str;
use Opal\Type\Unit;
use Time\Duration;

/**
 * Running or finished program. Call close() when done: there is no destructor,
 * because proc_close() blocks until the program ends.
 */
final class Process
{
    /** @var resource */
    private $handle;
    /** @var array<int, resource> */
    private array $pipes;
    private ?Status $exitStatus = null;

    /**
     * @param resource $handle
     * @param array<int, resource> $pipes
     */
    private function __construct(
        $handle,
        array $pipes,
    ) {
        $this->handle = $handle;
        $this->pipes = $pipes;
    }

    /**
     * @param resource $handle
     * @param array<int, resource> $pipes
     * @internal
     */
    public static function fromHandle($handle, array $pipes): self
    {
        return new self($handle, $pipes);
    }

    /** Kept once the program has ended: proc_get_status() reports the exit code only once. */
    public function status(): Status
    {
        if ($this->exitStatus !== null) {
            return $this->exitStatus;
        }

        $status = Status::from($this->handle);

        if (!$status->isRunning()) {
            $this->exitStatus = $status;
        }

        return $status;
    }

    public function isRunning(): bool
    {
        return $this->status()->isRunning();
    }

    /** @return Result<int, ProcessNotStarted> */
    public function pid(): Result
    {
        $pid = $this->status()->pid();

        if ($pid > 0) {
            return Result::ok($pid);
        }

        return Result::err(new ProcessNotStarted());
    }

    /**
     * Checks every 10 ms. After a timeout, the program keeps running.
     *
     * @return Result<Status, ProcessTimeout>
     */
    public function wait(?Duration $timeout = null): Result
    {
        $start = Instant::now();

        while ($this->isRunning()) {
            if ($timeout !== null && $start->elapsed() >= $timeout) {
                return Result::err(new ProcessTimeout('Process wait timed out'));
            }

            \usleep(10000); // 10ms
        }

        return Result::ok($this->status());
    }

    /**
     * Takes a signal number, SIGTERM by default. Ok if the program has already ended.
     *
     * @return Result<Unit, ProcessSignalFailed>
     */
    public function kill(int $signal = Signal::TERM): Result
    {
        if (!$this->isRunning()) {
            return Result::ok(Unit::new());
        }

        $result = \proc_terminate($this->handle, $signal);

        if ($result) {
            return Result::ok(Unit::new());
        }

        return Result::err(new ProcessSignalFailed());
    }

    /** @return Option<resource> */
    public function stdin(): Option
    {
        return $this->getPipe(0);
    }

    /** @return Option<resource> */
    public function stdout(): Option
    {
        return $this->getPipe(1);
    }

    /** @return Option<resource> */
    public function stderr(): Option
    {
        return $this->getPipe(2);
    }

    /** @return Result<StreamWriter, StreamWriteFailed> */
    public function stdinWriter(): Result
    {
        $stdin = $this->stdin();

        if ($stdin->isSome()) {
            return Result::ok(StreamWriter::from($stdin->unwrap()));
        }

        return Result::err(new StreamWriteFailed('Failed to get stdin'));
    }

    /**
     * Writes and flushes. Returns the number of bytes written.
     *
     * @return Result<int, StreamWriteFailed|StreamFlushFailed>
     */
    public function writeStdin(string | Str $data): Result
    {
        $writer = $this->stdinWriter();

        if ($writer->isErr()) {
            return Result::err($writer->unwrapErr());
        }

        $writeResult = $writer->unwrap()->write($data);

        if ($writeResult->isErr()) {
            return $writeResult;
        }

        $flushResult = $writer->unwrap()->flush();

        if ($flushResult->isErr()) {
            return Result::err($flushResult->unwrapErr());
        }

        return $writeResult;
    }

    /**
     * What is available now, without waiting.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readStdout(): Result
    {
        $stdout = $this->stdout();

        if ($stdout->isNone()) {
            return Result::err(new StreamReadFailed('Failed to get stdout'));
        }

        \stream_set_blocking($stdout->unwrap(), false);
        $data = \stream_get_contents($stdout->unwrap());

        if ($data !== false) {
            return Result::ok(Str::from($data));
        }

        return Result::err(new StreamReadFailed());
    }

    /**
     * What is available now, without waiting.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readStderr(): Result
    {
        $stderr = $this->stderr();

        if ($stderr->isNone()) {
            return Result::err(new StreamReadFailed('Failed to get stderr'));
        }

        \stream_set_blocking($stderr->unwrap(), false);
        $data = \stream_get_contents($stderr->unwrap());

        if ($data !== false) {
            return Result::ok(Str::from($data));
        }

        return Result::err(new StreamReadFailed());
    }

    /**
     * Closes stdin, reads stdout and stderr together and waits for the end. A redirected stream
     * gives ''. Kills the program with SIGKILL on timeout or read error.
     *
     * @return Result<Output, ProcessTimeout|StreamReadFailed>
     */
    public function output(Duration $timeout): Result
    {
        $this->stdin()->inspect(static fn($stream) => \fclose($stream));

        return $this
            ->drain($timeout)
            ->inspectErr(fn() => $this->kill(Signal::KILL))
            ->map(fn(array $buffers): Output => Output::of(
                Str::from($buffers[1]),
                Str::from($buffers[2]),
                $this->status(),
            ));
    }

    public function close(): void
    {
        foreach ($this->pipes as $pipe) {
            /** @psalm-suppress RedundantConditionGivenDocblockType */
            if (\is_resource($pipe)) {
                \fclose($pipe);
            }
        }

        /** @psalm-suppress RedundantConditionGivenDocblockType */
        if (\is_resource($this->handle)) {
            \proc_close($this->handle);
        }
    }

    /**
     * Reads stdout and stderr until both end and the program has exited.
     *
     * @return Result<array{1: string, 2: string}, ProcessTimeout|StreamReadFailed>
     */
    private function drain(Duration $timeout): Result
    {
        /** @var array<1|2, resource> $open */
        $open = \array_intersect_key($this->pipes, [1 => true, 2 => true]);
        $buffers = [1 => '', 2 => ''];
        $start = Instant::now();

        foreach ($open as $stream) {
            \stream_set_blocking($stream, false);
        }

        while ($open !== [] || $this->isRunning()) {
            if ($start->elapsed() >= $timeout) {
                return Result::err(new ProcessTimeout());
            }

            if ($open === []) {
                \usleep(10000); // 10ms

                continue;
            }

            $ready = $open;
            $write = null;
            $except = null;
            $changed = @\stream_select($ready, $write, $except, 0, 50000); // 50ms

            if ($changed === false || $changed === 0) {
                continue;
            }

            /** @var array<1|2, resource> $ready */
            foreach ($ready as $fd => $stream) {
                $chunk = @\fread($stream, 8192);

                if ($chunk === false) {
                    return Result::err(new StreamReadFailed());
                }

                $buffers[$fd] .= $chunk;

                if (\feof($stream)) {
                    \fclose($stream);
                    unset($open[$fd]);
                }
            }
        }

        return Result::ok($buffers);
    }

    /** @return Option<resource> */
    private function getPipe(int $fd): Option
    {
        if (isset($this->pipes[$fd])) {
            /** @var Option<resource> */
            return Option::some($this->pipes[$fd]);
        }

        /** @var Option<resource> */
        return Option::none();
    }
}
