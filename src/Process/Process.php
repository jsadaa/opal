<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Option\Option;
use Opal\Process\Exception\ProcessNotStarted;
use Opal\Process\Exception\ProcessSignalFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Duration;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\SystemTime;
use Opal\Type\Str;
use Opal\Type\Unit;

/**
 * Represents a running or finished process.
 *
 * This class wraps mutable OS resources (process handle, pipes) and is
 * intentionally NOT marked @psalm-immutable.
 */
final class Process
{
    /** @var resource */
    private $handle;
    /** @var array<int, resource> */
    private array $pipes;
    private SystemTime $startTime;
    private ?Status $exitStatus = null;

    /**
     * @param resource $handle
     * @param array<int, resource> $pipes
     */
    private function __construct(
        $handle,
        array $pipes,
        SystemTime $startTime,
    ) {
        $this->handle = $handle;
        $this->pipes = $pipes;
        $this->startTime = $startTime;
    }

    /**
     * @param resource $handle
     * @param array<int, resource> $pipes
     */
    public static function ofHandle($handle, array $pipes): self
    {
        return new self($handle, $pipes, SystemTime::now());
    }

    /**
     * Returns the process status, caching the result after termination.
     *
     * PHP's proc_get_status() only returns the correct exit code on the
     * first call after termination — subsequent calls return -1. Caching
     * the Status on first termination detection prevents this race.
     */
    public function status(): Status
    {
        if ($this->exitStatus !== null) {
            return $this->exitStatus;
        }

        $status = Status::of($this->handle);

        if (!$status->isRunning()) {
            $this->exitStatus = $status;
        }

        return $status;
    }

    public function isRunning(): bool
    {
        return $this->status()->isRunning();
    }

    /**
     * @return Result<int, ProcessNotStarted>
     */
    public function pid(): Result
    {
        $pid = $this->status()->pid();

        if ($pid > 0) {
            /** @var Result<int, ProcessNotStarted> */
            return Result::ok($pid);
        }

        /** @var Result<int, ProcessNotStarted> */
        return Result::err(new ProcessNotStarted());
    }

    /**
     * Waits for the process to finish with optional timeout.
     *
     * @return Result<Status, ProcessTimeout|TimeOverflow>
     */
    public function wait(?Duration $timeout = null): Result
    {
        $deadline = $timeout !== null
            ? SystemTime::now()->add($timeout)
            : null;

        if ($deadline !== null && $deadline->isErr()) {
            /** @var Result<Status, ProcessTimeout|TimeOverflow> */
            return $deadline;
        }

        while ($this->isRunning()) {
            if ($deadline !== null) {
                $now = SystemTime::now();

                if ($now->ge($deadline->unwrap())) {
                    /** @var Result<Status, ProcessTimeout|TimeOverflow> */
                    return Result::err(new ProcessTimeout('Process wait timed out'));
                }
            }

            \usleep(10000); // 10ms
        }

        /** @var Result<Status, ProcessTimeout|TimeOverflow> */
        return Result::ok($this->status());
    }

    /**
     * Kills the process with the specified signal.
     *
     * @return Result<Unit, ProcessSignalFailed>
     */
    public function kill(int $signal = \SIGTERM): Result
    {
        if (!$this->isRunning()) {
            /** @var Result<Unit, ProcessSignalFailed> */
            return Result::ok(Unit::new());
        }

        $result = \proc_terminate($this->handle, $signal);

        if ($result) {
            /** @var Result<Unit, ProcessSignalFailed> */
            return Result::ok(Unit::new());
        }

        /** @var Result<Unit, ProcessSignalFailed> */
        return Result::err(new ProcessSignalFailed());
    }

    /**
     * @return Option<resource>
     */
    public function stdin(): Option
    {
        return $this->getPipe(0);
    }

    /**
     * @return Option<resource>
     */
    public function stdout(): Option
    {
        return $this->getPipe(1);
    }

    /**
     * @return Option<resource>
     */
    public function stderr(): Option
    {
        return $this->getPipe(2);
    }

    /**
     * Gets a writer for stdin.
     *
     * @return Result<StreamWriter, StreamReadFailed>
     */
    public function stdinWriter(): Result
    {
        $stdin = $this->stdin();

        if ($stdin->isSome()) {
            /** @var Result<StreamWriter, StreamReadFailed> */
            return Result::ok(StreamWriter::of($stdin->unwrap()));
        }

        /** @var Result<StreamWriter, StreamReadFailed> */
        return Result::err(new StreamReadFailed('Failed to get stdin'));
    }

    /**
     * Writes data to the process's stdin and flushes immediately, returning the number of bytes written.
     *
     * @return Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed>
     */
    public function writeStdin(string | Str $data): Result
    {
        $writer = $this->stdinWriter();

        if ($writer->isErr()) {
            /** @var Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed> */
            return Result::err($writer->unwrapErr());
        }

        $writeResult = $writer->unwrap()->write($data);

        if ($writeResult->isErr()) {
            /** @var Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed> */
            return $writeResult;
        }

        $flushResult = $writer->unwrap()->flush();

        if ($flushResult->isErr()) {
            /** @var Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed> */
            return Result::err($flushResult->unwrapErr());
        }

        /** @var Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed> */
        return $writeResult;
    }

    /**
     * Reads all available data from stdout.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readStdout(): Result
    {
        $stdout = $this->stdout();

        if ($stdout->isNone()) {
            /** @var Result<Str, StreamReadFailed> */
            return Result::err(new StreamReadFailed('Failed to get stdout'));
        }

        \stream_set_blocking($stdout->unwrap(), false);
        $data = \stream_get_contents($stdout->unwrap());

        if ($data !== false) {
            /** @var Result<Str, StreamReadFailed> */
            return Result::ok(Str::of($data));
        }

        /** @var Result<Str, StreamReadFailed> */
        return Result::err(new StreamReadFailed());
    }

    /**
     * Reads all available data from stderr.
     *
     * @return Result<Str, StreamReadFailed>
     */
    public function readStderr(): Result
    {
        $stderr = $this->stderr();

        if ($stderr->isNone()) {
            /** @var Result<Str, StreamReadFailed> */
            return Result::err(new StreamReadFailed('Failed to get stderr'));
        }

        \stream_set_blocking($stderr->unwrap(), false);
        $data = \stream_get_contents($stderr->unwrap());

        if ($data !== false) {
            /** @var Result<Str, StreamReadFailed> */
            return Result::ok(Str::of($data));
        }

        /** @var Result<Str, StreamReadFailed> */
        return Result::err(new StreamReadFailed());
    }

    /**
     * Collects all output from the process using stream_select for efficiency.
     *
     * When stdout or stderr are redirected (to a file, /dev/null, etc.),
     * no pipe exists for that stream. In that case the corresponding output
     * is returned as an empty string — the data went where the caller asked.
     *
     * @return Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow>
     */
    public function output(Duration $timeout): Result
    {
        $stdinResult = $this->stdin();

        if ($stdinResult->isSome()) {
            $stdinStream = $stdinResult->unwrap();
            \fclose($stdinStream);
        }

        $stdoutOpt = $this->stdout();
        $stderrOpt = $this->stderr();

        $stdoutStream = $stdoutOpt->isSome() ? $stdoutOpt->unwrap() : null;
        $stderrStream = $stderrOpt->isSome() ? $stderrOpt->unwrap() : null;

        // No pipes at all — both streams are redirected. Just wait.
        if ($stdoutStream === null && $stderrStream === null) {
            $waitResult = $this->wait($timeout);

            if ($waitResult->isErr()) {
                $this->kill(\SIGKILL);

                /** @var Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow> */
                return Result::err($waitResult->unwrapErr());
            }

            /** @var Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow> */
            return Result::ok(Output::of(Str::of(''), Str::of(''), $this->status()));
        }

        if ($stdoutStream !== null) {
            \stream_set_blocking($stdoutStream, false);
        }

        if ($stderrStream !== null) {
            \stream_set_blocking($stderrStream, false);
        }

        $deadline = SystemTime::now()->add($timeout);

        if ($deadline->isErr()) {
            /** @var Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow> */
            return $deadline;
        }

        $stdout = '';
        $stderr = '';

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                $this->kill(\SIGKILL);

                /** @var Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow> */
                return Result::err(new ProcessTimeout());
            }

            $read = [];

            if ($stdoutStream !== null && !\feof($stdoutStream)) {
                $read[] = $stdoutStream;
            }

            if ($stderrStream !== null && !\feof($stderrStream)) {
                $read[] = $stderrStream;
            }

            if ($read === [] && !$this->isRunning()) {
                break;
            }

            if ($read !== []) {
                $write = null;
                $except = null;
                $changed = @\stream_select($read, $write, $except, 0, 50000); // 50ms

                if ($changed !== false && $changed > 0) {
                    foreach ($read as $stream) {
                        $data = \fread($stream, 8192);

                        if ($data !== false && $data !== '') {
                            if ($stream === $stdoutStream) {
                                $stdout .= $data;
                            } else {
                                $stderr .= $data;
                            }
                        }
                    }
                }
            } else {
                \usleep(10000); // 10ms - process still running but streams at EOF
            }
        }

        // Final read for any remaining data
        if ($stdoutStream !== null) {
            $remaining = \stream_get_contents($stdoutStream);

            if ($remaining !== false) {
                $stdout .= $remaining;
            }

            \fclose($stdoutStream);
        }

        if ($stderrStream !== null) {
            $remaining = \stream_get_contents($stderrStream);

            if ($remaining !== false) {
                $stderr .= $remaining;
            }

            \fclose($stderrStream);
        }

        /** @var Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow> */
        return Result::ok(Output::of(
            Str::of($stdout),
            Str::of($stderr),
            $this->status(),
        ));
    }

    /**
     * Closes all pipes and the process handle.
     */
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
     * @return Option<resource>
     */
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
