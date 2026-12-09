# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `Opal\Time\Instant`, a monotonic clock for measuring elapsed time, unaffected by changes to the system clock.
- `Char::tryFrom()`, which returns `Err(InvalidCharacter)` where `Char::from()` throws: `from()` is for literals, `tryFrom()` for input.

### Changed

- Constructors that convert one source are renamed from `of` to `from`, like `Option::from()` and `Duration::fromSeconds()`: `Str::from()`, `Integer::from()`, `Path::from()`, `Sequence::fromArray()`, `Char::fromDigit()`, `SystemTime::fromTimestamp()` and the like. `of()` stays for elements and components: `Sequence::of()`, `Set::of()`, `Map::of()`, `Pair::of()`, `Output::of()`.
- `Metadata::of()` is renamed `Metadata::read()`: it calls `lstat()` and can fail, which a verb shows, as for `File::open()`.
- `ProcessBuilder::withArgs()` and `StreamWriter::writeLines()` declare their `array|Sequence` parameter type natively.
- `Some`, `None`, `Ok`, `Err`, `Process::fromHandle()`, `Status::from()` and `Status::fromArray()` are marked `@internal`.
- `Str::matches()` and `matchIndices()` return `Result<Sequence<…>, RegexError>`: an invalid pattern gave an empty Sequence and a PHP warning.
- `Str::forceUtf8()` returns `Err(InvalidSourceCharacters)` when the string is not valid in the source encoding, instead of replacing the invalid characters with `?`.
- `IO::print()`, `println()`, `eprint()` and `eprintln()` throw `FormatError` on a formatting error, as `Fmt::str()` does, instead of returning `Err(WriteFailed)` without writing anything.
- `Str::forceUtf8()` returns `Err(UnknownEncoding)` for an encoding name that mbstring does not know, instead of throwing a `ValueError`.
- `Path::isFile()` follows symlinks, like `isDir()`: `File::remove()` and `File::rename()` accept a symlink to a file and act on the link.
- `FileType` has an `Other` case for FIFOs, sockets and devices, which `fromMode()` and `Metadata` reported as `RegularFile`.
- `StreamReader` reads ahead by blocks and keeps the bytes it has not returned for the next read: read a stream only through one `StreamReader`.
- `Process::stdinWriter()` and `writeStdin()` return `Err(StreamWriteFailed)` instead of `Err(StreamReadFailed)` when stdin is not a pipe.
- `StreamWriter::flush()` returns `Result<Unit, StreamFlushFailed>` instead of `Result<null, StreamFlushFailed>`, like every other Opal method without a value.
- `Command::output()` returns typed errors instead of a `Str`: the error of `run()` when the program could not run, or the new `ProcessFailed` on a non-zero exit code, whose message is stderr and whose `output()` gives the whole `Output`.
- `Command::spawn()` on a pipeline throws `PipelineSpawnNotAllowed` instead of returning it in `Err`: it can only come from a bug in the calling code.
- `Str::normalize()` types `$form` as `'NFC'|'NFD'|'NFKC'|'NFKD'` for Psalm and returns `Result<Str, NormalizationError>`: no more `Err` for an invalid form, nor a `\RuntimeException` for a missing intl, which Opal requires.
- `Char::fromDigit()` takes an `int<0, 9>` checked by Psalm, no longer an `Integer`, and no longer throws.
- `Path::startsWith()` compares whole components, like `stripPrefix()`: `/usr/local` no longer starts with `/us`. It also accepts a `Path`.
- `Path::endsWith()` compares whole components too: `file.txt` no longer ends with `.txt`, use `extension()`. It also accepts a `Path`.
- `Directory::rename()`, `Path::join()` and `Path::stripPrefix()` accept `string|Path`, and `IO::readLine()` and `Str::wrap()` accept `Str|string`, like the rest of Opal.
- `Link::sym()` no longer checks that `$source` exists, like `symlink(2)`: the check resolved a relative target from the current directory instead of the link's, and forbade broken links made on purpose.
- `Integer::clamp()` and `Double::clamp()` throw a `ValueError` when `$min > $max`, or for `Double` when a bound is `NAN`: `Integer` returned `$min` and `Double` swapped the bounds.
- `Sequence` no longer checks at runtime that its indexes and counts are not negative: Psalm checks their `int<0, max>`, and a negative value is outside the contract.
- `Sequence::swap()` returns the sequence unchanged when an index is out of bounds, like `insertAt()` and `removeAt()`, instead of `Err(IndexOutOfBounds)`: it returns a `Sequence`, no longer a `Result`.
- `Str` position and length parameters take an `int<0, max>` checked by Psalm (`int<1, max>` for `wrap()`), no longer an `Integer`, which Psalm cannot bound, and no longer check at runtime for a negative value or a zero width.
- `Json::validate()` types `$flags` as `0|1048576` for Psalm, `0` or `JSON_INVALID_UTF8_IGNORE`: `json_validate()` throws a `ValueError` for any other flag.
- `Str::matches()`, `matchIndices()`, `removeMatches()` and `replaceRegex()` return `Err(RegexError)` for an empty pattern, which PCRE refuses, instead of no match or the string unchanged.
- `Fmt::str()` and `tryStr()` treat a `{name}` without its named argument as an error, like a `{}` without its positional one, instead of leaving it as is: a typo such as `{nmae}` no longer goes unnoticed. A placeholder is `{}` or `{identifier}`; other braces, such as `{"a": 1}`, stay text.
- The first parameter of `IO::println()`, `print()`, `eprintln()` and `eprint()` is renamed from `$message` to `$template`, like `Fmt::str()`: a named argument `message:` clashed with it, and so did `target:`, `newline:` and `args:` with internal parameters. `template` is now the only name a placeholder cannot use.
- `Result::flatMap()` accepts a callback with another error type and returns `Result<U, E|F>`: chaining `File::readString()` into `Json::decode()`, as the docs show, failed Psalm.
- `IO::readLine()` always reads with `fgets()` instead of `readline()` when the extension is loaded: it behaves the same on every PHP build, without history nor arrow keys. With libedit and piped input, `readline()` kept the `\r` of a Windows line break, returned the `\n` as an extra empty line and did not print the prompt.
- `Str::wrap()` breaks between words at every width: with `$width` ≤ 3, it cut every `$width` characters, which left spaces at the edges of lines and line breaks inside them.
- `Path::from()` accepts a `Path` and `Str::from()` a `Str`, which come back as is: code that takes `string|Path` or `string|Str` converts with `from()` alone.
- `Path::ancestors()` returns a `Sequence<Path>`, empty for `/` and for a bare name, instead of a `Sequence<Option<Path>>` whose elements were all `Some` but the last, always `None`.

### Removed

- `FileType::of()`, which reported a missing path as `RegularFile`: use `Metadata::read($path)` and `fileType()`.
- `FileTimes::withCreated()` and `created()`: `File::setTimes()` ignored the creation time, which PHP cannot set.
- `InvalidNormalizationForm`: Psalm checks the form given to `Str::normalize()`.
- `InvalidDigit`: Psalm checks the digit given to `Char::fromDigit()`.
- The Windows check of `Link` and `ProcessBuilder`, which threw a `\RuntimeException` outside Opal's exceptions: Opal supports Unix only, as the README states.
- `IndexOutOfBounds`, which only `Sequence::swap()` returned, and `CollectionExceptionInterface`, which no other exception implemented.

### Fixed

- `Str` regex methods handle bracket delimiters: `matches('{b}i')` no longer loses its modifiers.
- `RegexError` carries the PCRE compilation message instead of "Internal error".
- `Directory::rename()` passes paths starting with `-` to its `mv` fallback as paths, not options.
- `Link::sym()` and `Link::hard()` return `Err(AlreadyExists)` when `$dest` is a broken symlink: `sym()` followed it and created the link at its target.
- `Directory::rename()` no longer requires read access to the directory, which `rename()` does not need: it returns `PermissionDenied` when an existing parent directory is not writable.
- `File::rename()` to a missing parent directory returns `RenameFailed` instead of `PermissionDenied`.
- `File::writeAtomic()` and `writeAtomicSync()` no longer leave the handle closed when they fail, which made the next call throw a `TypeError`. They keep the temporary file's handle instead of reopening the file, so a file made read-only after it was opened is written without error.
- `ProcessBuilder::spawn()` of an unknown command returns `Err(ProcessSpawnFailed)` without a PHP warning.
- `Process::output()`, and so `Command::run()` and `output()`, return `Err(StreamReadFailed)` when a read fails, instead of ignoring it until the timeout and returning `ProcessTimeout`.
- `Set::map()`, `flatMap()`, `filterMap()`, `toArray()` and `Map::flatMap()` run in linear time instead of quadratic.
- `Map`, `Set` and `Sequence::unique()` compare floats exactly: `0.1 + 0.2` and `0.3` were one key, because `(string)` rounds to 14 digits. All `NAN` values make one key, without a PHP warning, and `-0.0` is `0.0`.
- `Double::toInt()`, `round()`, `floor()`, `ceil()` and `truncate()` saturate: `NAN` gives 0 and a value beyond the `int` range gives `PHP_INT_MAX` or `PHP_INT_MIN`, where the plain cast gave an arbitrary value and a PHP warning.
- Converting `Double::nan()` to a string gives `NAN` without the PHP 8.6 warning.
- `SystemTime::now()` and `Metadata::read()` are no longer declared `@psalm-pure`: Psalm now flags them in pure code.
- `Str::splitWhitespace()` no longer throws a `TypeError` on invalid UTF-8.
- `Str::escapeUnicode()` and `escapeDebug()` write invalid UTF-8 as `\u{fffd}` instead of `\u{3f}` and `?`, and run in linear time instead of quadratic.
- `Str::isAlphabetic()`, `isPunctuation()` and the other `IntlChar` checks return `false` on invalid UTF-8, and run in linear time instead of quadratic.
- `Str::wrap()` collapses whitespace even when the string fits in `$width`, as documented, instead of returning it unchanged.
- `Char::from()` throws `InvalidCharacter` on invalid UTF-8, which it accepted before failing later with a `TypeError`.
- `Char::toUppercase()` and `toLowercase()` map one code point to one (`ß` stays `ß`) instead of throwing `InvalidCharacter`.
- `IO` works outside the CLI SAPI: without the `STDOUT` constants, it opens `php://stdout` and the like instead of failing with a fatal error.
- `StreamDescriptor::inherit()` and `Command` pipelines work outside the CLI SAPI: they used the `STDIN`, `STDOUT` and `STDERR` constants, undefined there, and failed with a fatal error.
- `StreamReader::readUntil()` no longer runs a `stream_select()` and an `fgetc()` per byte: about ten times faster on a 1 MB line. A timeout in `readAll()` or `readUntil()` no longer loses what was read: the next read returns it.
- `StreamWriter::writeChunked()` waits for room on a full non-blocking stream instead of retrying in a loop that kept the CPU busy.
- `StreamReader::from()` and `StreamWriter::withBufferSize()` type their buffer size as `int<1, max>`, so Psalm flags a 0, with which `writeChunked()` looped forever.
- `Process::kill()` and process timeouts no longer need `ext-pcntl`: without it, its `SIGTERM` and `SIGKILL` constants were undefined and they threw an `Error`.
- Process timeouts (`Process::wait()`, `output()`, `StreamReader::readAll()`, `readUntil()`, `Command`) run on the monotonic clock, so a change to the system clock no longer shortens or lengthens them. `TimeOverflow` and `TimeUnderflow` leave their error types: a negative timeout expires at once.
- `Sequence::resize()` types its size as `int<0, max>`: Psalm refused 0, which empties the sequence.
- `Integer::div()`, `divFloor()`, `divCeil()`, `checkedDiv()` and `saturatingDiv()` accept a negative or zero divisor for Psalm: their `int<1, max>` type refused them, while they divide by a negative and return `Err(DivisionByZero)` for 0.

## [0.1.0] - 2026-12-08

First public release. Any 0.x release may break the API: see [Stability](docs/stability.md).

### Added

- `Option` and `Result` for absence and failure, with `map`, `flatMap`, `match` and the usual combinators.
- Immutable collections: `Sequence`, `Map`, `Set` and `Pair`.
- `Str` and `Char` for UTF-8 text; `Integer` (checked, saturating and wrapping arithmetic) and `Double`.
- Filesystem: `File` (read-only by default, `OpenMode::ReadWrite` to write), `Directory`, `Link`, `Path`, `Metadata`, `Permissions` and `FileTimes`.
- Process: `Command` for one-shot runs and pipelines with timeouts, `ProcessBuilder` and `Process` for interactive processes.
- `Fmt` for `{}` formatting, `IO` for stdin, stdout and stderr, `Json` for encoding, decoding and validation.
- `SystemTime`, using PHP's native `Time\Duration` for time spans.

### Known limitations

- Unix only (Linux, macOS), PHP 8.6 or later.
- `IO` and `Command` pipelines need the CLI SAPI. `Process::kill()` and process timeouts need `ext-pcntl`.
- Not on Packagist: install from GitHub, see the [README](README.md#installation).

[Unreleased]: https://github.com/jsadaa/opal/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/jsadaa/opal/releases/tag/v0.1.0
