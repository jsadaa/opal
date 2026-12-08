<?php

declare(strict_types = 1);

namespace Opal\Io;

use Opal\Fmt\Fmt;
use Opal\Io\Exception\ReadFailed;
use Opal\Io\Exception\WriteFailed;
use Opal\Result\Result;
use Opal\Type\Str;
use Opal\Type\Unit;

/**
 * Standard streams of the current process, CLI only. With $args, the message is a Fmt template
 * and a format error returns Err(WriteFailed).
 */
final readonly class IO
{
    /** @return Result<Unit, WriteFailed> */
    public static function println(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream(\STDOUT, $message, true, ...$args);
    }

    /** @return Result<Unit, WriteFailed> */
    public static function print(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream(\STDOUT, $message, false, ...$args);
    }

    /** @return Result<Unit, WriteFailed> */
    public static function eprintln(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream(\STDERR, $message, true, ...$args);
    }

    /** @return Result<Unit, WriteFailed> */
    public static function eprint(Str | string $message, mixed ...$args): Result
    {
        return self::writeToStream(\STDERR, $message, false, ...$args);
    }

    /**
     * Strips the line break. Uses readline() when available, fgets(STDIN) otherwise.
     *
     * @return Result<Str, ReadFailed>
     */
    public static function readLine(?Str $prompt = null): Result
    {
        $promptStr = $prompt?->toString();

        if (\function_exists('readline')) {
            /** @psalm-suppress ImpureFunctionCall */
            $input = \readline($promptStr ?? '');
        } else {
            if ($promptStr !== null) {
                @\fwrite(\STDOUT, $promptStr);
            }

            /** @psalm-suppress ImpureFunctionCall */
            $input = \fgets(\STDIN);
        }

        if ($input === false) {
            return Result::err(new ReadFailed());
        }

        // fgets includes trailing newline, readline does not
        if (!\function_exists('readline')) {
            $input = \rtrim($input, "\n\r");
        }

        return Result::ok(Str::of($input));
    }

    /**
     * @param resource $stream
     * @return Result<Unit, WriteFailed>
     */
    private static function writeToStream(mixed $stream, Str | string $message, bool $newline, mixed ...$args): Result
    {
        $output = $message instanceof Str ? $message->toString() : $message;

        if (\count($args) > 0) {
            $formatResult = Fmt::tryStr($output, ...$args);

            if ($formatResult->isErr()) {
                return Result::err(new WriteFailed($formatResult->unwrapErr()->getMessage()));
            }

            $output = $formatResult->unwrap()->toString();
        }

        $text = $newline ? $output . \PHP_EOL : $output;

        /** @psalm-suppress ImpureFunctionCall */
        $written = @\fwrite($stream, $text);

        if ($written === false) {
            return Result::err(new WriteFailed());
        }

        return Result::ok(Unit::new());
    }
}
