# IO

Static methods to write to stdout and stderr and to read a line from stdin, returning a `Result` instead of failing silently. With extra arguments, `$template` is a [`Fmt`](./fmt.md) template. Files are in [Filesystem](./filesystem.md), the streams of child processes in [Process](./process.md).

Outside the CLI SAPI (FPM, CGI), where the `STDIN`, `STDOUT` and `STDERR` constants do not exist, `IO` opens `php://stdin`, `php://stdout` and `php://stderr`: it writes to the process's own streams, not to the HTTP response.

| Method                                                | Returns                     | Notes                                                                                         |
| ----------------------------------------------------- | --------------------------- | --------------------------------------------------------------------------------------------- |
| `IO::println(Str\|string $template, mixed ...$args)`  | `Result<Unit, WriteFailed>` | stdout, then `PHP_EOL`.                                                                       |
| `IO::print(Str\|string $template, mixed ...$args)`    | `Result<Unit, WriteFailed>` | stdout, no line break.                                                                        |
| `IO::eprintln(Str\|string $template, mixed ...$args)` | `Result<Unit, WriteFailed>` | stderr, then `PHP_EOL`.                                                                       |
| `IO::eprint(Str\|string $template, mixed ...$args)`   | `Result<Unit, WriteFailed>` | stderr, no line break.                                                                        |
| `IO::readLine(Str\|string\|null $prompt = null)`      | `Result<Str, ReadFailed>`   | One line, without its line break. Prints `$prompt` first. `Err` at the end of input (Ctrl+D). |

A formatting error, such as a missing argument, throws `FormatError` before anything is written, as [`Fmt::str()`](./fmt.md) does: a wrong template is a bug in the calling code. `readLine()` reads stdin with `fgets()` : no history nor arrow keys, but the same behavior on every PHP build, with or without the readline extension.

## Examples

```php
use Opal\Io\IO;

IO::println('Hello, {}!', 'Alice');                         // "Hello, Alice!\n"
IO::println('Connecting to {host}:{port}', host: 'db', port: 5432);
IO::eprintln('Config error: {}', $error->getMessage());
IO::print('Continue? [y/N] ');
```

Ask for a value and check it:

```php
use Opal\Result\Result;
use Opal\Type\Str;

$port = IO::readLine(Str::from('Port: '))
    ->flatMap(fn(Str $input) => $input->trim()->parseInt())
    ->flatMap(fn(int $n) => $n >= 1 && $n <= 65535
        ? Result::ok($n)
        : Result::err(new InvalidPort($n)),
    );

$port->match(
    fn(int $p) => IO::println('Starting on port {}', $p),
    fn(\Throwable $e) => IO::eprintln('Invalid port: {}', $e->getMessage()),
);
```

Report an error without breaking a chain:

```php
use Opal\Filesystem\File;

$config = File::readString('/etc/app/config.json')
    ->inspectErr(fn(\Throwable $e) => IO::eprintln('Using defaults: {}', $e->getMessage()))
    ->unwrapOr(Str::from('{}'));
```
