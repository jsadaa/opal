# Process Module

> [!WARNING]
> Unix-only. Calls into the Process module fail with `\RuntimeException` on Windows.

Safe, immutable-builder API for spawning OS processes. Commands are built immutably; shell interpretation is bypassed for security; all I/O is wrapped in `Result`. Classes holding mutable OS resources (`Process`, `StreamReader`, `StreamWriter`) are intentionally not `@psalm-immutable`. See [Design: Mutable Resource Handles](./design.md#the-exception-mutable-handles-for-os-resources) for the rationale.

## Choosing between Command and ProcessBuilder

The Process module provides two builder APIs. The fundamental difference is **lifecycle management**: `Command` manages the full process lifecycle (spawn, collect output, close), while `ProcessBuilder` returns a raw `Process` handle that you control entirely.

Think of it like `file_get_contents()` vs `fopen()`/`fread()`/`fclose()` — one handles everything, the other gives you direct control.

| | Command | ProcessBuilder |
|---|---|---|
| **Lifecycle** | Managed — `run()` handles spawn, output collection, and cleanup | Manual — `spawn()` returns a `Process` you must close yourself |
| **Execution modes** | `run()`, `output()`, `spawn()` | `spawn()` only |
| **Pipeline** | Built-in `pipe()` | Not available |
| **Timeout** | Built-in (30s default) | Manual via `Process::wait()` / `Process::output()` |
| **Environment isolation** | `withEnv()` only (always inherits parent) | `withEnv()`, `withoutInheritEnv()`, `clearEnv()` |
| **Bulk arguments** | One at a time (`withArg()`) | `withArg()` and `withArgs(array)` |
| **Stream config** | Named helpers (`fromFile`, `toFile`, `quiet`) | Per-stream (`withStdin`, `withStdout`, `withStderr`) |
| **Real-time I/O** | Not available | Write to stdin, read stdout/stderr incrementally |

**Use `Command` when** you want to execute a command and get its result — the most common case. It handles resource cleanup, enforces timeouts, and supports pipelines out of the box.

**Use `ProcessBuilder` when** you need to interact with a process while it runs (write to stdin, read output incrementally), require full environment control (`clearEnv`, `withoutInheritEnv`), or are building a wrapper that manages its own process lifecycle.

`Command` exposes a `builder()` escape hatch to retrieve its inner `ProcessBuilder` when you need to cross over.

## Table of Contents

- [Choosing between Command and ProcessBuilder](#choosing-between-command-and-processbuilder)
- [Command](#command)
- [ProcessBuilder](#processbuilder)
- [Process](#process)
- [Pipeline](#pipeline)
- [Stream I/O](#stream-io)
  - [StreamReader](#streamreader)
  - [StreamWriter](#streamwriter)
- [Stream Configuration](#stream-configuration)
  - [StreamDescriptor](#streamdescriptor)
  - [ProcessStreams](#processstreams)
  - [FileDescriptor](#filedescriptor)
- [Output and Status](#output-and-status)
  - [Output](#output)
  - [Status](#status)
- [Error Handling](#error-handling)

## Command

`Command` is the recommended entry point for most use cases. It wraps `ProcessBuilder` with an immutable, fluent API and manages the full process lifecycle: spawning, output collection, timeout enforcement, and resource cleanup are all handled internally.

Sensible defaults: 30-second timeout, piped stdin/stdout/stderr, current working directory.

### Creation

```php
use Opal\Process\Command;

// Create a command
$cmd = Command::of('ls');

// With Str type
$cmd = Command::of(Str::of('grep'));
```

### Adding Arguments

```php
// Single argument
$cmd = Command::of('grep')
    ->withArg('-r')
    ->withArg('pattern');

// Fluent chaining
$result = Command::of('find')
    ->withArg('/var/log')
    ->withArg('-name')
    ->withArg('*.log')
    ->output();
```

### Configuration

```php
// Set working directory
$cmd = Command::of('ls')->withWorkingDirectory('/var/www');

// Set environment variables
$cmd = Command::of('node')
    ->withEnv('NODE_ENV', 'production')
    ->withEnv('PORT', '3000');

// Set timeout
$cmd = Command::of('make')
    ->withTimeout(60);
```

### Execution

#### run()

Executes the command and returns the full `Output` on success, or an error on failure.

> [!IMPORTANT]
> `run()` always returns `Ok(Output)` when the process executes, regardless of exit code. A non-zero exit code is not an error — check `Output::isSuccess()` instead. `Err` is only returned for spawn or I/O failures (invalid command, spawn failed, timeout, stream read error).

```php
$result = Command::of('echo')
    ->withArg('hello')
    ->run()
    ->match(
        fn(Output $output) => $output->isSuccess()
            ? $output->stdout()->toString() // "hello\n"
            : 'Failed: ' . $output->stderr()->toString(),
        fn($error) => match (true) {
            $error instanceof ProcessTimeout => 'Timed out',
            $error instanceof ProcessSpawnFailed => 'Could not start',
            default => $error->getMessage(),
        },
    );
```

Monadic composition on the result:

```php
// Chain on success: extract and transform output
$lines = Command::of('ls')
    ->withArg('-la')
    ->run()
    ->map(fn(Output $output) => $output->stdout())
    ->map(fn(Str $content) => $content->lines());

// flatMap: run command then decode its output
$config = Command::of('cat')
    ->withArg('config.json')
    ->output()
    ->flatMap(fn(Str $content) => Json::decode($content->toString()));
```

#### output()

Convenience method that returns only stdout as `Str`.

```php
$result = Command::of('date')->output();

if ($result->isOk()) {
    echo $result->unwrap()->toString(); // "Thu Feb 6 14:30:00 UTC 2026\n"
}
```

Monadic composition:

```php
// Transform output
$version = Command::of('php')
    ->withArg('--version')
    ->output()
    ->map(fn(Str $content) => $content->lines()->first())
    ->flatMap(fn(Option $first) => $first->toResult(new \RuntimeException('No output')));

// Fallback with orElse
$content = Command::of('cat')
    ->withArg('/etc/app.conf')
    ->output()
    ->orElse(fn() => Command::of('cat')
        ->withArg('/etc/app.conf.default')
        ->output()
    );
```

#### spawn()

Starts the process without waiting for completion. Returns a `Process` handle. Pipeline commands cannot use `spawn()`; use `run()` or `output()` instead.

```php
$result = Command::of('sleep')
    ->withArg('10')
    ->spawn();

if ($result->isOk()) {
    $process = $result->unwrap();
    // Process is running in the background
    $process->kill();
    $process->close();
}
```

Monadic composition with spawn and output collection:

```php
$result = Command::of('grep')
    ->withArg('-r')
    ->withArg('TODO')
    ->withArg('src/')
    ->spawn()
    ->flatMap(fn(Process $process) => $process->output(Duration::ofSeconds(10)))
    ->map(fn(Output $output) => $output
        ->stdout()
        ->lines()
        ->size()
    );
```

### I/O Redirection

```php
// Redirect stdin from a file
$cmd = Command::of('sort')->fromFile('/tmp/data.txt');

// Redirect stdout to a file
$cmd = Command::of('ls')->toFile('/tmp/listing.txt');

// Redirect stderr to a file
$cmd = Command::of('make')->errorToFile('/tmp/errors.log');

// Suppress all output
$cmd = Command::of('make')->quiet();

// Custom stream configuration
$cmd = Command::of('cat')->withStreams(ProcessStreams::defaults());
```

### Escape to ProcessBuilder

When you need capabilities that `Command` does not expose (environment isolation, bulk arguments, per-stream descriptors), retrieve the inner `ProcessBuilder` with `builder()`:

```php
// Start with Command's convenience, then switch to ProcessBuilder for env isolation
$process = Command::of('node')
    ->withArg('server.js')
    ->withEnv('PORT', '3000')
    ->builder()                // ProcessBuilder
    ->withoutInheritEnv()      // not available on Command
    ->withArgs(['--verbose', '--watch'])
    ->spawn()
    ->unwrap();

// Then manage the process
$output = $process->output(Duration::ofSeconds(30));
$process->close();
```

## ProcessBuilder

`ProcessBuilder` is the lower-level API used internally by `Command`. Unlike `Command`, it exposes only `spawn()` and returns a raw `Process` handle — you are responsible for reading output, managing timeouts, and calling `close()` to release OS resources.

This is the right choice when you need to **interact with a running process** (write to stdin, read output incrementally, react to partial results) or require **full environment control** (`withoutInheritEnv()`, `clearEnv()`) that `Command` does not expose.

### Creation and Configuration

```php
use Opal\Process\ProcessBuilder;

$builder = ProcessBuilder::of('gcc')
    ->withArg('-o')
    ->withArg('output')
    ->withArg('main.c')
    ->withWorkingDirectory('/home/user/project')
    ->withEnv('CC', 'gcc-13');

// Add multiple arguments at once
$builder = ProcessBuilder::of('docker')
    ->withArgs(['build', '-t', 'myapp', '.']);
```

### Environment Control

> [!IMPORTANT]
> By default, the child process inherits the parent's environment variables. Custom variables set with `withEnv()` are merged on top. Use `clearEnv()` or `withoutInheritEnv()` to start with a clean environment.

```php
// Inherit parent env + add custom vars (default)
$builder = ProcessBuilder::of('node')
    ->withEnv('NODE_ENV', 'production');

// Only custom vars, no inheritance
$builder = ProcessBuilder::of('env')
    ->withoutInheritEnv()
    ->withEnv('ONLY_THIS', 'value');

// Clear everything and start fresh
$builder = ProcessBuilder::of('env')
    ->clearEnv()
    ->withEnv('CLEAN', 'slate');
```

### Spawning

`ProcessBuilder` uses `bypass_shell => true` with array command format, executing the command directly without shell interpretation. This prevents shell injection attacks; arguments are passed as-is to the process.

```php
$result = $builder->spawn();

$result->match(
    fn(Process $process) => 'Process started with PID: ' . $process->pid()->unwrap(),
    fn($error) => match (true) {
        $error instanceof InvalidCommand => 'Empty command',
        $error instanceof InvalidWorkingDirectory => $error->getMessage(),
        $error instanceof ProcessSpawnFailed => 'Failed to start process',
        default => $error->getMessage(),
    },
);
```

## Process

The `Process` class represents a running or finished OS process. It holds mutable resources (process handle, pipe file descriptors).

> [!CAUTION]
> `Process` wraps OS resources that must be explicitly released. Always call `close()` when done, even if the process has already finished. The `output()` method closes stdout and stderr pipes automatically, but `close()` must still be called to release the process handle itself.

### Lifecycle

```php
$process = ProcessBuilder::of('sleep')
    ->withArg('5')
    ->spawn()
    ->unwrap();

// Check if running
$process->isRunning(); // true

// Get PID
$pid = $process->pid()->unwrap();

// Wait for completion (with optional timeout)
$status = $process->wait(Duration::ofSeconds(10));

// Kill the process
$process->kill();           // SIGTERM
$process->kill(\SIGKILL);   // SIGKILL

// Release resources
$process->close();
```

### Reading Output

The `output()` method closes stdin, reads stdout and stderr simultaneously using `stream_select()` for non-blocking I/O multiplexing, and waits for the process to exit.

```php
$process = ProcessBuilder::of('echo')
    ->withArg('hello')
    ->spawn()
    ->unwrap();

// Collect all output
$output = $process->output(Duration::ofSeconds(5));

if ($output->isOk()) {
    echo $output->unwrap()->stdout()->toString(); // "hello\n"
    echo $output->unwrap()->stderr()->toString(); // ""
    echo $output->unwrap()->exitCode();  // 0
}

$process->close();
```

### Writing to stdin

```php
$process = ProcessBuilder::of('cat')
    ->spawn()
    ->unwrap();

// Write data to stdin
$process->writeStdin('Hello from PHP');

// Or get a StreamWriter for more control
$writer = $process->stdinWriter()->unwrap();
$writer->writeLine('Line 1');
$writer->writeLine('Line 2');
```

### Direct Stream Access

```php
// Access raw pipe resources via Option
$stdin  = $process->stdin();  // Option<resource>
$stdout = $process->stdout(); // Option<resource>
$stderr = $process->stderr(); // Option<resource>

// Read directly
$result = $process->readStdout(); // Result<Str, StreamReadFailed>
$result = $process->readStderr(); // Result<Str, StreamReadFailed>
```

## Pipeline

Pipelines connect the stdout of one command to the stdin of the next, similar to Unix pipes.

> [!IMPORTANT]
> Pipeline commands can only be executed with `run()` or `output()`. Calling `spawn()` on a pipeline returns a `PipelineSpawnNotAllowed` error.

```php
// Simple pipeline: echo | grep
$result = Command::of('echo')
    ->withArg('hello world')
    ->pipe(Command::of('grep')->withArg('world'))
    ->output();

echo $result->unwrap()->toString(); // "hello world\n"

// Multi-stage pipeline: echo | tr | sort | uniq
$result = Command::of('echo')
    ->withArg('banana apple cherry apple banana')
    ->pipe(Command::of('tr')->withArg(' ')->withArg("\n"))
    ->pipe(Command::of('sort'))
    ->pipe(Command::of('uniq'))
    ->output();

// "apple\nbanana\ncherry\n"
```

Monadic composition on pipeline results:

```php
// Chain pipeline result: count PHP files
$count = Command::of('find')
    ->withArg('.')
    ->withArg('-name')
    ->withArg('*.php')
    ->pipe(Command::of('wc')->withArg('-l'))
    ->output()
    ->map(fn(Str $s) => $s->trim())
    ->flatMap(fn(Str $s) => $s->parseInt());
```

## Stream I/O

### StreamReader

Non-blocking stream reader with timeout support using `stream_select()`.

```php
use Opal\Process\StreamReader;

$process = ProcessBuilder::of('cat')
    ->withArg('/var/log/syslog')
    ->spawn()
    ->unwrap();

$reader = StreamReader::of($process->stdout()->unwrap());

// Read all available data (non-blocking)
$data = $reader->readAvailable(); // Result<Str, StreamReadFailed>

// Read until EOF with timeout
$all = $reader->readAll(Duration::ofSeconds(5)); // Result<Str, StreamReadFailed|ProcessTimeout|TimeOverflow>

// Read until a delimiter
$line = $reader->readUntil("\n", Duration::ofSeconds(2));

// Check EOF
$reader->isEof();

// Close the stream
$reader->close();
```

### StreamWriter

Buffered stream writer with chunked writing support. Flushing is explicit: call `flush()` to force buffered data to the OS. For one-shot interactive writes that must reach the child immediately, use `Process::writeStdin()` which writes and flushes in a single call.

```php
use Opal\Process\StreamWriter;

$process = ProcessBuilder::of('cat')
    ->spawn()
    ->unwrap();

$writer = StreamWriter::of($process->stdin()->unwrap());

// Write data
$writer->write('Hello'); // Result<int, StreamWriteFailed>

// Write a line (appends line ending)
$writer->writeLine('World'); // Result<int, StreamWriteFailed>

// Write multiple lines
$writer->writeLines(['Line 1', 'Line 2', 'Line 3']);

// Write large data in chunks
$writer->writeChunked($largeData);

// Configure the writer
$writer = $writer
    ->withBufferSize(4096)
    ->withLineEnding(Str::of("\r\n"));

// Flush manually
$writer->flush(); // Result<null, StreamFlushFailed>
```

## Stream Configuration

### StreamDescriptor

Describes how a file descriptor should be set up for a process before it starts.

```php
use Opal\Process\StreamDescriptor;

// Pipe for inter-process communication
$desc = StreamDescriptor::pipe('r');   // read pipe
$desc = StreamDescriptor::pipe('w');   // write pipe

// File descriptor
$desc = StreamDescriptor::file('/tmp/output.log', 'w');
$desc = StreamDescriptor::file(Path::of('/tmp/input.txt'), 'r');

// From existing resource
$desc = StreamDescriptor::resource(\STDIN);

// Inherit from parent process
$desc = StreamDescriptor::inherit();

// Redirect to /dev/null
$desc = StreamDescriptor::null();

// Type checks
$desc->isPipe();     // bool
$desc->isFile();     // bool
$desc->isResource(); // bool
$desc->isInherit();  // bool
$desc->isNull();     // bool
```

### ProcessStreams

Immutable collection of stream descriptors for configuring process I/O.

```php
use Opal\Process\ProcessStreams;

// Default: all pipes (stdin=r, stdout=w, stderr=w)
$streams = ProcessStreams::defaults();

// Inherit all from parent
$streams = ProcessStreams::inherit();

// Redirect all to /dev/null
$streams = ProcessStreams::null();

// Customize individual streams
$streams = ProcessStreams::defaults()
    ->withStdin(StreamDescriptor::file('/tmp/input.txt', 'r'))
    ->withStdout(StreamDescriptor::file('/tmp/output.txt', 'w'))
    ->withStderr(StreamDescriptor::null());

// Custom file descriptor
$streams = $streams->withDescriptor(
    FileDescriptor::custom(3),
    StreamDescriptor::pipe('w'),
);

// Convert to proc_open format
$descriptorArray = $streams->toDescriptorArray();
```

### FileDescriptor

Represents a file descriptor number in a process.

```php
use Opal\Process\FileDescriptor;

$stdin  = FileDescriptor::stdin();    // fd 0
$stdout = FileDescriptor::stdout();   // fd 1
$stderr = FileDescriptor::stderr();   // fd 2
$custom = FileDescriptor::custom(3);  // fd 3

// Inspection
$fd->toInt();     // int
$fd->isStdin();   // bool
$fd->isStdout();  // bool
$fd->isStderr();  // bool

// Equality
$fd->eq(FileDescriptor::stdin()); // bool
```

## Output and Status

### Output

Immutable value object holding the result of a process execution.

```php
$output = Command::of('ls')->withArg('-la')->run()->unwrap();

$output->stdout();    // Str - standard output content
$output->stderr();    // Str - standard error content
$output->exitCode();  // int - exit code
$output->isSuccess(); // bool - exit code == 0
$output->isFailure(); // bool - exit code != 0

// toString() returns stdout on success, stderr on failure
$output->toString();
```

### Status

Immutable snapshot of process state from `proc_get_status`.

> [!CAUTION]
> `proc_get_status()` only returns the correct exit code on the **first** call after process termination. Subsequent calls return `-1`. The `Status` object captures this snapshot, so always use it from the first call.

```php
$process = ProcessBuilder::of('sleep')
    ->withArg('1')
    ->spawn()
    ->unwrap();

$status = $process->status();

$status->command();    // Str
$status->pid();        // int
$status->isRunning();  // bool
$status->isSignaled(); // bool
$status->isStopped();  // bool
$status->exitCode();   // int
$status->termSignal(); // int
$status->stopSignal(); // int
$status->isSuccess();  // bool (exitCode == 0)
$status->isFailure();  // bool (exitCode != 0)
```

## Error Handling

All error types extend standard PHP exception classes and follow the project's established pattern for typed errors. The Process module uses dedicated error classes in `Process\Error\`:

| Error Class | Extends | Description |
|---|---|---|
| `InvalidCommand` | `InvalidArgumentException` | Empty command string |
| `InvalidWorkingDirectory` | `InvalidArgumentException` | Working directory does not exist |
| `ProcessSpawnFailed` | `RuntimeException` | `proc_open` returned false |
| `ProcessTimeout` | `RuntimeException` | Process or read operation exceeded timeout |
| `ProcessSignalFailed` | `RuntimeException` | `proc_terminate` failed |
| `PipelineSpawnNotAllowed` | `LogicException` | Attempted to `spawn()` a pipeline |
| `StreamReadFailed` | `RuntimeException` | Failed to read from stream or stream not available |
| `StreamWriteFailed` | `RuntimeException` | Failed to write to stream |
| `StreamFlushFailed` | `RuntimeException` | Failed to flush stream buffer |
| `ProcessNotStarted` | `LogicException` | Process has no valid PID |

All error types can be pattern-matched in `Result` handlers:

```php
$result = Command::of('nonexistent-command')->run();

echo $result->match(
    fn(Output $output) => $output->isSuccess()
        ? 'OK: ' . $output->stdout()->toString()
        : 'Exited with code ' . $output->exitCode() . ': ' . $output->stderr()->toString(),
    fn($error) => match (true) {
        $error instanceof ProcessSpawnFailed => 'Could not start process',
        $error instanceof ProcessTimeout => 'Process timed out',
        $error instanceof StreamReadFailed => 'Could not read output',
        default => 'Error: ' . $error->getMessage(),
    },
);
```

Monadic composition for error normalization and fallback:

```php
// mapErr to normalize errors
$output = Command::of('make')
    ->run()
    ->mapErr(fn($e) => match(true) {
        $e instanceof ProcessTimeout => new \RuntimeException('Build timed out'),
        $e instanceof ProcessSpawnFailed => new \RuntimeException('Build command not found'),
        default => $e,
    });

// orElse for retry/fallback
$result = Command::of('npm')
    ->withArg('ci')
    ->run()
    ->orElse(fn() => Command::of('npm')->withArg('install')->run());
```
