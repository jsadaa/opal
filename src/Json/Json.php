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
 * Json module provides safe wrapper methods for encoding, decoding, and validating JSON data.
 *
 * @psalm-immutable
 */
final readonly class Json
{
    /**
     * Encode a PHP value to JSON string.
     *
     * @param mixed $data The data to encode.
     * @param int $flags Flags to pass to json_encode.
     * @param int<1, 2147483647> $depth Maximum depth of the data structure.
     * @return Result<string, JsonEncodingError> The encoded JSON string or an error.
     */
    public static function encode(mixed $data, int $flags = 0, int $depth = 512): Result {
        try {
            $encoded = \json_encode($data instanceof Str ? $data->toString() : $data, $flags | \JSON_THROW_ON_ERROR, $depth);
        } catch (\JsonException $e) {
            /** @var Result<string, JsonEncodingError> */
            return Result::err(new JsonEncodingError($e->getMessage(), $e->getCode(), $e));
        }

        /** @var Result<string, JsonEncodingError> */
        return Result::ok($encoded);
    }

    /**
     * Encode a PHP value to JSON string wrapped in a Str
     *
     * @param mixed $data The data to encode.
     * @param int $flags Flags to pass to json_encode.
     * @param int<1, 2147483647> $depth Maximum depth of the data structure.
     * @return Result<Str, JsonEncodingError> The encoded JSON Str or an error.
     */
    public static function encodeToStr(mixed $data, int $flags = 0, int $depth = 512): Result {
        try {
            $encoded = \json_encode($data instanceof Str ? $data->toString() : $data, $flags | \JSON_THROW_ON_ERROR, $depth);
        } catch (\JsonException $e) {
            /** @var Result<Str, JsonEncodingError> */
            return Result::err(new JsonEncodingError($e->getMessage(), $e->getCode(), $e));
        }

        // Technically it should never happen as we throw an exception on error, but psalm does not understand that.
        if ($encoded === false) {
            /** @var Result<Str, JsonEncodingError> */
            return Result::err(new JsonEncodingError(\json_last_error_msg()));
        }

        /** @var Result<Str, JsonEncodingError> */
        return Result::ok(Str::of($encoded));
    }

    /**
     * Decode a JSON string to PHP value.
     *
     * @param string|Str $json The JSON string to decode.
     * @param int $flags Flags to pass to json_decode.
     * @param int<1, 2147483647> $depth Maximum depth of the data structure.
     * @return Result<mixed, JsonDecodingError> The decoded PHP value or an error.
     */
    public static function decode(string | Str $json, int $flags = 0, int $depth = 512): Result {
        try {
            /** @var mixed $decoded */
            $decoded = \json_decode($json instanceof Str ? $json->toString() : $json, true, $depth, $flags | \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            /** @var Result<mixed, JsonDecodingError> */
            return Result::err(new JsonDecodingError($e->getMessage(), $e->getCode(), $e));
        }

        /** @var Result<mixed, JsonDecodingError> */
        return Result::ok($decoded);
    }

    /**
     * Validate a JSON string.
     *
     * @param string|Str $json The JSON string to validate.
     * @param int $flags Flags to pass to json_validate.
     * @param int<1, 2147483647> $depth Maximum depth of the data structure.
     * @return Result<Unit, JsonValidationError> The validation result
     */
    public static function validate(string | Str $json, int $flags = 0, int $depth = 512): Result {
        /** @var Result<Unit, JsonValidationError> */
        return \json_validate($json instanceof Str ? $json->toString() : $json, $depth, $flags)
            ? Result::ok(Unit::new())
            : Result::err(new JsonValidationError(\json_last_error_msg()));
    }
}
