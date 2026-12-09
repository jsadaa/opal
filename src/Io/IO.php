<?php

declare(strict_types = 1);

namespace Opal\Io;

use Opal\Fmt\Exception\FormatError;
use Opal\Fmt\Fmt;
use Opal\Io\Exception\ReadFailed;
use Opal\Io\Exception\WriteFailed;
use Opal\Result\Result;
use Opal\Type\Str;
use Opal\Type\Unit;

/**
 * Standard streams of the current process. With $args, the message is a Fmt template
 * and a format error throws FormatError, as Fmt::str() does.
 */
final readonly class IO
{
    /**
     * @throws FormatError
     * @return Result<Unit, WriteFailed>
     */
    public static function println(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream('stdout', $message, true, ...$args);
    }

    /**
     * @throws FormatError
     * @return Result<Unit, WriteFailed>
     */
    public static function print(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream('stdout', $message, false, ...$args);
    }

    /**
     * @throws FormatError
     * @return Result<Unit, WriteFailed>
     */
    public static function eprintln(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream('stderr', $message, true, ...$args);
    }

    /**
     * @throws FormatError
     * @return Result<Unit, WriteFailed>
     */
    public static function eprint(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream('stderr', $message, false, ...$args);
    }

    /**
     * Strips the line break. Uses readline() when available, fgets(STDIN) otherwise.
     *
     * @return Result<Str, ReadFailed>
     */
    public static function readLine(Str | string | null $prompt = null): Result
    {
        $promptStr = $prompt instanceof Str ? $prompt->toString() : $prompt;

        if (\function_exists('readline')) {
            /** @psalm-suppress ImpureFunctionCall */
            $input = \readline($promptStr ?? '');
        } else {
            $stdin = self::standardStream('stdin');

            if ($stdin === false) {
                return Result::err(new ReadFailed());
            }

            if ($promptStr !== null) {
                $stdout = self::standardStream('stdout');

                if ($stdout !== false) {
                    @\fwrite($stdout, $promptStr);
                }
            }

            /** @psalm-suppress ImpureFunctionCall */
            $input = \fgets($stdin);
        }

        if ($input === false) {
            return Result::err(new ReadFailed());
        }

        // fgets includes trailing newline, readline does not
        if (!\function_exists('readline')) {
            $input = \rtrim($input, "\n\r");
        }

        return Result::ok(Str::from($input));
    }

    /**
     * @param 'stdout'|'stderr' $target
     * @throws FormatError
     * @return Result<Unit, WriteFailed>
     */
    private static function writeToStream(string $target, Str | string $message, bool $newline, mixed ...$args): Result
    {
        $output = $message instanceof Str ? $message->toString() : $message;

        if (\count($args) > 0) {
            $output = Fmt::str($output, ...$args)->toString();
        }

        $text = $newline ? $output . \PHP_EOL : $output;
        $stream = self::standardStream($target);

        if ($stream === false) {
            return Result::err(new WriteFailed());
        }

        /** @psalm-suppress ImpureFunctionCall */
        $written = @\fwrite($stream, $text);

        if ($written === false) {
            return Result::err(new WriteFailed());
        }

        return Result::ok(Unit::new());
    }

    /**
     * The STDIN, STDOUT and STDERR constants only exist in the CLI SAPI. Elsewhere (FPM, CGI),
     * php://stdin and the like open a copy of the same file descriptor.
     *
     * @param 'stdin'|'stdout'|'stderr' $name
     * @return resource|false
     * @psalm-suppress ImpureFunctionCall
     */
    private static function standardStream(string $name): mixed
    {
        return match ($name) {
            'stdin' => \defined('STDIN') ? \STDIN : @\fopen('php://stdin', 'r'),
            'stdout' => \defined('STDOUT') ? \STDOUT : @\fopen('php://stdout', 'w'),
            'stderr' => \defined('STDERR') ? \STDERR : @\fopen('php://stderr', 'w'),
        };
    }
}
