<?php

declare(strict_types = 1);

namespace Opal\Json;

use Opal\Json\Exception\JsonDecodingError;
use Opal\Json\Exception\JsonEncodingError;
use Opal\Json\Exception\JsonValidationError;
use Opal\Result\Result;
use Opal\Type\Str;
use Opal\Type\Unit;

/**
 * encode() and decode() add JSON_THROW_ON_ERROR to $flags. Every method returns the error as an Err.
 *
 * @psalm-immutable
 */
final readonly class Json
{
    /**
     * @param int<1, 2147483647> $depth
     * @return Result<string, JsonEncodingError>
     */
    public static function encode(mixed $data, int $flags = 0, int $depth = 512): Result
    {
        try {
            /** @var string $encoded JSON_THROW_ON_ERROR: json_encode() throws instead of returning false */
            $encoded = \json_encode($data instanceof Str ? $data->toString() : $data, $flags | \JSON_THROW_ON_ERROR, $depth);
        } catch (\JsonException $e) {
            return Result::err(new JsonEncodingError($e->getMessage(), $e->getCode(), $e));
        }

        return Result::ok($encoded);
    }

    /**
     * @param int<1, 2147483647> $depth
     * @return Result<Str, JsonEncodingError>
     */
    public static function encodeToStr(mixed $data, int $flags = 0, int $depth = 512): Result
    {
        try {
            $encoded = \json_encode($data instanceof Str ? $data->toString() : $data, $flags | \JSON_THROW_ON_ERROR, $depth);
        } catch (\JsonException $e) {
            return Result::err(new JsonEncodingError($e->getMessage(), $e->getCode(), $e));
        }

        // At this point, $encoded is necessarily a string as we pass JSON_THROW_ON_ERROR flag, but psalm does not understand that
        \assert(\is_string($encoded));

        return Result::ok(Str::from($encoded));
    }

    /**
     * Objects become associative arrays.
     *
     * @param int<1, 2147483647> $depth
     * @return Result<mixed, JsonDecodingError>
     */
    public static function decode(string | Str $json, int $flags = 0, int $depth = 512): Result
    {
        try {
            /** @var mixed $decoded */
            $decoded = \json_decode($json instanceof Str ? $json->toString() : $json, true, $depth, $flags | \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return Result::err(new JsonDecodingError($e->getMessage(), $e->getCode(), $e));
        }

        return Result::ok($decoded);
    }

    /**
     * Checks without decoding. $flags is 0 or JSON_INVALID_UTF8_IGNORE, the only flag json_validate() accepts.
     *
     * @param 0|1048576 $flags
     * @param int<1, 2147483647> $depth
     * @return Result<Unit, JsonValidationError>
     */
    public static function validate(string | Str $json, int $flags = 0, int $depth = 512): Result
    {
        /** @psalm-suppress ImpureFunctionCall */
        return \json_validate($json instanceof Str ? $json->toString() : $json, $depth, $flags)
            ? Result::ok(Unit::new())
            : Result::err(new JsonValidationError(\json_last_error_msg()));
    }
}
