# Process

Run external programs, on Unix only. Arguments reach the program as they are, without a shell (`proc_open()` with an argument array), so they cannot inject shell syntax. Failures to start, time out or read return a `Result`; the errors live in `Opal\Process\Exception`.

`Process::kill()` and every timeout send signals, so they need `ext-pcntl`. Pipelines and `StreamDescriptor::inherit()` use the `STDIN`, `STDOUT` and `STDERR` constants, which only exist in the CLI SAPI.

Two entry points:

- `Command` runs a program to the end and returns its output. It handles the timeout (30 s by default), pipelines and redirections, and closes everything. Use it unless you need the other one.
- `ProcessBuilder` starts a program and hands you the `Process`: write to its stdin or read its output while it runs, choose exactly which environment it gets. Reading, timeouts and `close()` are then up to you.

`Command::builder()` returns the `ProcessBuilder` behind a `Command`.

|             | `Command`                                            | `ProcessBuilder`                                     |
| ----------- | ---------------------------------------------------- | ---------------------------------------------------- |
| Runs with   | `run()`, `output()`, `spawn()`                       | `spawn()`, then the `Process` methods                |
| Pipelines   | `pipe()`                                             | No                                                   |
| Timeout     | Built in, 30 s by default                            | Pass one to `Process::wait()` or `Process::output()` |
| Environment | Inherited, plus `withEnv()`                          | Also `withoutInheritEnv()` and `clearEnv()`          |
| Arguments   | `withArg()`                                          | Also `withArgs()`                                    |
| Streams     | `fromFile()`, `toFile()`, `errorToFile()`, `quiet()` | `withStdin()`, `withStdout()`, `withStderr()`        |

## Command

| Method                                           | Returns                                                                                                                                      | Notes                                                                                                 |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `Command::of(string\|Str $name)`                 | `Command`                                                                                                                                    | Piped streams, current directory, inherited environment.                                              |
| `withArg(string\|Str $arg)`                      | `Command`                                                                                                                                    |                                                                                                       |
| `withWorkingDirectory(string\|Path $path)`       | `Command`                                                                                                                                    |                                                                                                       |
| `withEnv(string\|Str $name, string\|Str $value)` | `Command`                                                                                                                                    | Added to the inherited environment.                                                                   |
| `withTimeout(int\|Duration $timeout)`            | `Command`                                                                                                                                    | An `int` counts seconds.                                                                              |
| `fromFile($path)`                                | `Command`                                                                                                                                    | stdin from a file.                                                                                    |
| `toFile($path)`, `errorToFile($path)`            | `Command`                                                                                                                                    | stdout, or stderr, to a file.                                                                         |
| `quiet()`                                        | `Command`                                                                                                                                    | stdout and stderr to `/dev/null`.                                                                     |
| `withStreams(ProcessStreams $streams)`           | `Command`                                                                                                                                    |                                                                                                       |
| `pipe(Command\|ProcessBuilder $next)`            | `Command`                                                                                                                                    | Sends the stdout of this command to the stdin of `$next`.                                             |
| `run()`                                          | `Result<Output, InvalidCommand\|InvalidWorkingDirectory\|ProcessSpawnFailed\|ProcessTimeout\|StreamReadFailed\|TimeOverflow\|TimeUnderflow>` | `Ok` whatever the exit code: check `Output::isSuccess()`.                                             |
| `output()`                                       | `Result<Str, Str>`                                                                                                                           | stdout. On a non-zero exit code, `Err` holds stderr; when the program did not run, the error message. |
| `spawn()`                                        | `Result<Process, InvalidCommand\|InvalidWorkingDirectory\|ProcessSpawnFailed\|PipelineSpawnNotAllowed>`                                      | Starts without waiting. Not for pipelines.                                                            |
| `builder()`                                      | `ProcessBuilder`                                                                                                                             |                                                                                                       |

In a pipeline, the stderr of every stage but the last goes to the stderr of the PHP process: a pipe nobody reads would block the stage. The last stage's stderr ends up in `Output`. When a stage fails to start or the timeout expires, the stages still running are killed with `SIGKILL`.

## ProcessBuilder

| Method                                                                 | Returns                                                                        | Notes                                                       |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ----------------------------------------------------------- |
| `ProcessBuilder::of(string\|Str $command)`                             | `ProcessBuilder`                                                               | Piped streams, current directory, inherited environment.    |
| `withArg(string\|Str $arg)`                                            | `ProcessBuilder`                                                               |                                                             |
| `withArgs(array<string>\|Sequence<Str> $args)`                         | `ProcessBuilder`                                                               |                                                             |
| `withWorkingDirectory(string\|Path $path)`                             | `ProcessBuilder`                                                               |                                                             |
| `withEnv(string\|Str $name, string\|Str $value)`                       | `ProcessBuilder`                                                               | Added on top of the inherited environment.                  |
| `withoutInheritEnv()`                                                  | `ProcessBuilder`                                                               | Stops inheriting; keeps the variables set with `withEnv()`. |
| `clearEnv()`                                                           | `ProcessBuilder`                                                               | Drops the variables set so far and stops inheriting.        |
| `withInheritEnv()`                                                     | `ProcessBuilder`                                                               | Inherits again, the default.                                |
| `withStdin(StreamDescriptor $d)`, `withStdout(...)`, `withStderr(...)` | `ProcessBuilder`                                                               |                                                             |
| `withStreams(ProcessStreams $streams)`                                 | `ProcessBuilder`                                                               |                                                             |
| `streams()`                                                            | `ProcessStreams`                                                               |                                                             |
| `spawn()`                                                              | `Result<Process, InvalidCommand\|InvalidWorkingDirectory\|ProcessSpawnFailed>` |                                                             |

## Process

A running or finished program. Call `close()` when you are done, usually in a `finally`: there is no destructor to do it, because `proc_close()` blocks until the program ends ([design.md](./design.md#the-exception-mutable-handles-for-os-resources)).

| Method                            | Returns                                                                         | Notes                                                                                                                                           |
| --------------------------------- | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `pid()`                           | `Result<int, ProcessNotStarted>`                                                |                                                                                                                                                 |
| `isRunning()`                     | `bool`                                                                          |                                                                                                                                                 |
| `status()`                        | `Status`                                                                        | Kept once the program has ended: `proc_get_status()` reports the exit code only once.                                                           |
| `wait(?Duration $timeout = null)` | `Result<Status, ProcessTimeout\|TimeOverflow\|TimeUnderflow>`                   | Checks every 10 ms. Without a timeout, waits as long as it takes. After a timeout, the program keeps running.                                   |
| `output(Duration $timeout)`       | `Result<Output, ProcessTimeout\|StreamReadFailed\|TimeOverflow\|TimeUnderflow>` | Closes stdin, reads stdout and stderr together, waits for the end. A redirected stream gives `''`. Kills the program with `SIGKILL` on timeout. |
| `kill(int $signal = SIGTERM)`     | `Result<Unit, ProcessSignalFailed>`                                             | `Ok` if the program has already ended.                                                                                                          |
| `writeStdin(string\|Str $data)`   | `Result<int, StreamReadFailed\|StreamWriteFailed\|StreamFlushFailed>`           | Writes and flushes. Returns the number of bytes written.                                                                                        |
| `stdinWriter()`                   | `Result<StreamWriter, StreamReadFailed>`                                        | For several writes.                                                                                                                             |
| `readStdout()`, `readStderr()`    | `Result<Str, StreamReadFailed>`                                                 | What is available now, without waiting.                                                                                                         |
| `stdin()`, `stdout()`, `stderr()` | `Option<resource>`                                                              | The raw pipe, `None` when the stream is not a pipe.                                                                                             |
| `close()`                         | `void`                                                                          | Closes the pipes and the process handle.                                                                                                        |

## Output and Status

`Output` is what `run()` and `Process::output()` return.

| Method                       | Returns  | Notes                                 |
| ---------------------------- | -------- | ------------------------------------- |
| `stdout()`, `stderr()`       | `Str`    |                                       |
| `exitCode()`                 | `int`    |                                       |
| `isSuccess()`, `isFailure()` | `bool`   | Exit code `0` or not.                 |
| `toString()`                 | `string` | stdout on success, stderr on failure. |

`Status` is a snapshot of `proc_get_status()`.

| Method                                                                     | Returns |
| -------------------------------------------------------------------------- | ------- |
| `command()`                                                                | `Str`   |
| `pid()`, `exitCode()`, `termSignal()`, `stopSignal()`                      | `int`   |
| `isRunning()`, `isSignaled()`, `isStopped()`, `isSuccess()`, `isFailure()` | `bool`  |

## Streams

`StreamReader` and `StreamWriter` work on a raw pipe, such as `Process::stdout()->unwrap()`.

| Method                                                             | Returns                                                                      | Notes                                                       |
| ------------------------------------------------------------------ | ---------------------------------------------------------------------------- | ----------------------------------------------------------- |
| `StreamReader::of(resource $stream, int $bufferSize = 8192)`       | `StreamReader`                                                               |                                                             |
| `readAvailable()`                                                  | `Result<Str, StreamReadFailed>`                                              | Up to `$bufferSize` bytes, without waiting.                 |
| `readAll(Duration $timeout)`                                       | `Result<Str, StreamReadFailed\|ProcessTimeout\|TimeOverflow\|TimeUnderflow>` | Until the end of the stream.                                |
| `readUntil(string\|Str $delimiter, Duration $timeout)`             | `Result<Str, StreamReadFailed\|ProcessTimeout\|TimeOverflow\|TimeUnderflow>` | Delimiter included; what was read if the stream ends first. |
| `isEof()`                                                          | `bool`                                                                       |                                                             |
| `close()`                                                          | `void`                                                                       |                                                             |
| `StreamWriter::of(resource $stream)`                               | `StreamWriter`                                                               | 8192-byte chunks, `PHP_EOL` line ending.                    |
| `withBufferSize(int $size)`, `withLineEnding(string\|Str $ending)` | `StreamWriter`                                                               |                                                             |
| `write(string\|Str $data)`                                         | `Result<int, StreamWriteFailed>`                                             | Bytes written. Goes straight to the stream.                 |
| `writeLine(string\|Str $line)`                                     | `Result<int, StreamWriteFailed>`                                             | Adds the line ending.                                       |
| `writeLines(array<string>\|Sequence<Str> $lines)`                  | `Result<int, StreamWriteFailed>`                                             |                                                             |
| `writeChunked(string\|Str $data)`                                  | `Result<int, StreamWriteFailed>`                                             | Writes `$bufferSize` bytes at a time.                       |
| `flush()`                                                          | `Result<null, StreamFlushFailed>`                                            | Flushes PHP's stream buffer.                                |

`ProcessStreams` tells a builder how to set up the child's file descriptors, one `StreamDescriptor` each.

| Method                                                                 | Returns                    | Notes                                              |
| ---------------------------------------------------------------------- | -------------------------- | -------------------------------------------------- |
| `ProcessStreams::defaults()`                                           | `ProcessStreams`           | stdin, stdout and stderr as pipes.                 |
| `ProcessStreams::inherit()`                                            | `ProcessStreams`           | The parent's streams.                              |
| `ProcessStreams::null()`                                               | `ProcessStreams`           | All three to `/dev/null`.                          |
| `withStdin(StreamDescriptor $d)`, `withStdout(...)`, `withStderr(...)` | `ProcessStreams`           |                                                    |
| `withDescriptor(FileDescriptor $fd, StreamDescriptor $d)`              | `ProcessStreams`           | Any descriptor number.                             |
| `get(FileDescriptor $fd)`                                              | `Option<StreamDescriptor>` |                                                    |
| `toDescriptorArray()`                                                  | `array`                    | In the `proc_open()` format.                       |
| `StreamDescriptor::pipe(string\|Str $mode = 'r')`                      | `StreamDescriptor`         |                                                    |
| `StreamDescriptor::file(string\|Path $path, string\|Str $mode = 'r')`  | `StreamDescriptor`         |                                                    |
| `StreamDescriptor::resource(resource $r)`                              | `StreamDescriptor`         | An open stream.                                    |
| `StreamDescriptor::inherit()`                                          | `StreamDescriptor`         | The parent's stream for that descriptor. CLI only. |
| `StreamDescriptor::null()`                                             | `StreamDescriptor`         | `/dev/null`.                                       |
| `isPipe()`, `isFile()`, `isResource()`, `isInherit()`, `isNull()`      | `bool`                     |                                                    |
| `FileDescriptor::stdin()`, `stdout()`, `stderr()`, `custom(int $n)`    | `FileDescriptor`           | Descriptors 0, 1, 2, or any other.                 |
| `toInt()`                                                              | `int`                      |                                                    |
| `isStdin()`, `isStdout()`, `isStderr()`, `eq(FileDescriptor $other)`   | `bool`                     |                                                    |

## Examples

Run a command and handle each outcome:

```php
use Opal\Process\Command;
use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\Output;

$message = Command::of('git')
    ->withArg('status')
    ->withArg('--short')
    ->withWorkingDirectory('/srv/app')
    ->withTimeout(10)
    ->run()
    ->match(
        fn(Output $out) => $out->isSuccess() ? $out->stdout()->toString() : 'git failed: ' . $out->stderr(),
        fn(\Throwable $e) => $e instanceof ProcessTimeout ? 'git timed out' : $e->getMessage(),
    );
```

Read the output, then parse it:

```php
use Opal\Type\Str;

$files = Command::of('find')
    ->withArg('src')
    ->withArg('-name')
    ->withArg('*.php')
    ->pipe(Command::of('wc')->withArg('-l'))
    ->output()                                  // Result<Str, Str>
    ->flatMap(fn(Str $out) => $out->trim()->parseInt());
```

Talk to a running program:

```php
use Opal\Process\ProcessBuilder;
use Time\Duration;

$process = ProcessBuilder::of('sort')
    ->spawn()
    ->unwrap();

try {
    $process->writeStdin("pear\napple\nfig\n");
    $sorted = $process->output(Duration::fromSeconds(5)); // Ok(Output), stdout "apple\nfig\npear\n"
} finally {
    $process->close();
}
```

Start from a `Command`, finish with the builder for a clean environment:

```php
$process = Command::of('node')
    ->withArg('server.js')
    ->builder()
    ->clearEnv()
    ->withEnv('PATH', '/usr/bin')
    ->withEnv('PORT', '3000')
    ->spawn();
```
