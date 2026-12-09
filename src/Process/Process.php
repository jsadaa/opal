<?php

declare(strict_types = 1);

namespace Opal\Process;

use Opal\Internal\Signal;
use Opal\Option\Option;
use Opal\Process\Exception\ProcessNotStarted;
use Opal\Process\Exception\ProcessSignalFailed;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Exception\StreamReadFailed;
use Opal\Result\Result;
use Opal\Time\Exception\TimeOverflow;
use Opal\Time\Exception\TimeUnderflow;
use Opal\Time\SystemTime;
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
     * @internal
     */
    public static function ofHandle($handle, array $pipes): self
    {
        return new self($handle, $pipes, SystemTime::now());
    }

    /** Kept once the program has ended: proc_get_status() reports the exit code only once. */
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
     * @return Result<Status, ProcessTimeout|TimeOverflow|TimeUnderflow>
     */
    public function wait(?Duration $timeout = null): Result
    {
        $deadline = $timeout !== null
            ? SystemTime::now()->add($timeout)
            : null;

        if ($deadline !== null && $deadline->isErr()) {
            return Result::err($deadline->unwrapErr());
        }

        while ($this->isRunning()) {
            if ($deadline !== null) {
                $now = SystemTime::now();

                if ($now->ge($deadline->unwrap())) {
                    return Result::err(new ProcessTimeout('Process wait timed out'));
                }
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

    /** @return Result<StreamWriter, StreamReadFailed> */
    public function stdinWriter(): Result
    {
        $stdin = $this->stdin();

        if ($stdin->isSome()) {
            return Result::ok(StreamWriter::of($stdin->unwrap()));
        }

        return Result::err(new StreamReadFailed('Failed to get stdin'));
    }

    /**
     * Writes and flushes. Returns the number of bytes written.
     *
     * @return Result<int, StreamReadFailed|Exception\StreamWriteFailed|Exception\StreamFlushFailed>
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
            return Result::ok(Str::of($data));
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
            return Result::ok(Str::of($data));
        }

        return Result::err(new StreamReadFailed());
    }

    /**
     * Closes stdin, reads stdout and stderr together and waits for the end. A redirected stream
     * gives ''. Kills the program with SIGKILL on timeout.
     *
     * @return Result<Output, ProcessTimeout|StreamReadFailed|TimeOverflow|TimeUnderflow>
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
                $this->kill(Signal::KILL);

                return Result::err($waitResult->unwrapErr());
            }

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
            return Result::err($deadline->unwrapErr());
        }

        $stdout = '';
        $stderr = '';

        while (true) {
            if (SystemTime::now()->ge($deadline->unwrap())) {
                $this->kill(Signal::KILL);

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

        return Result::ok(Output::of(
            Str::of($stdout),
            Str::of($stderr),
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
