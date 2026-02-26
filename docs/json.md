# Json Module

> [!NOTE]
> **Design Philosophy**: This module is a thin, safe wrapper around PHP's native `json_encode`, `json_decode`, and `json_validate` functions. Instead of throwing exceptions or returning `false`, all operations return `Result` types with dedicated error classes, consistent with the rest of the library.

The Json module provides immutable, type-safe JSON encoding, decoding, and validation.

## Table of Contents

- [Encoding](#encoding)
- [Decoding](#decoding)
- [Validation](#validation)
- [Error Handling](#error-handling)

## Encoding

### encode()

Encodes a PHP value to a JSON string.

```php
use Opal\Json\Json;

$result = Json::encode(['name' => 'Alice', 'age' => 30]);
// Result::ok('{"name":"Alice","age":30}')

$result = Json::encode(['html' => '<p>Hello</p>'], \JSON_HEX_TAG);
// Result::ok('{"html":"\u003Cp\u003EHello\u003C\/p\u003E"}')

// Str values are automatically converted
$result = Json::encode(Str::of('hello'));
// Result::ok('"hello"')

// Encoding errors return typed Result
$resource = \fopen('php://memory', 'r');
$result = Json::encode(['res' => $resource]);
// Result::err(JsonEncodingError)
\fclose($resource);
```

### encodeToStr()

Same as `encode()`, but wraps the result in a `Str` type.

```php
$result = Json::encodeToStr(['key' => 'value']);
// Result::ok(Str::of('{"key":"value"}'))

if ($result->isOk()) {
    $json = $result->unwrap(); // Str instance
    echo $json->contains('key'); // true
}
```

### Parameters

Both encoding methods accept:

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$data` | `mixed` | (required) | The value to encode |
| `$flags` | `int` | `0` | `json_encode` flags (e.g. `JSON_PRETTY_PRINT`) |
| `$depth` | `int<1, 2147483647>` | `512` | Maximum nesting depth |

> [!TIP]
> `JSON_THROW_ON_ERROR` is always added internally. You don't need to include it in your flags.

## Decoding

### decode()

Decodes a JSON string to a PHP value. Always decodes to associative arrays (not objects).

```php
$result = Json::decode('{"name":"Alice","scores":[10,20,30]}');
// Result::ok(['name' => 'Alice', 'scores' => [10, 20, 30]])

// Accepts Str type
$result = Json::decode(Str::of('[1, 2, 3]'));
// Result::ok([1, 2, 3])

// Invalid JSON returns typed error
$result = Json::decode('{not valid}');
// Result::err(JsonDecodingError)
```

### Parameters

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$json` | `string\|Str` | (required) | The JSON string to decode |
| `$flags` | `int` | `0` | `json_decode` flags |
| `$depth` | `int<1, 2147483647>` | `512` | Maximum nesting depth |

## Validation

### validate()

Validates a JSON string without decoding it. Returns `Result<Unit, JsonValidationError>`.

```php
use Opal\Type\Unit;

$result = Json::validate('{"valid": true}');
// Result::ok(Unit)

$result = Json::validate('{invalid}');
// Result::err(JsonValidationError)

// Practical usage: validate before decoding
Json::validate($input)->match(
    fn(Unit $_) => Json::decode($input)->unwrap(),
    fn(JsonValidationError $e) => throw $e,
);
```

> [!TIP]
> `json_validate()` (PHP 8.3+) is faster than `json_decode()` for validation only, as it doesn't allocate the decoded structure.

## Error Handling

All error types extend `RuntimeException` and include the underlying PHP JSON error message.

| Error Class | Trigger | Example Message |
|---|---|---|
| `JsonEncodingError` | `json_encode` failure | `Type is not supported` |
| `JsonDecodingError` | `json_decode` failure | `Syntax error` |
| `JsonValidationError` | `json_validate` failure | `Syntax error` |

```php
// Using match
$result = Json::decode($untrustedInput);

$result->match(
    fn(mixed $data) => processData($data),
    fn(JsonDecodingError $error) => logError($error->getMessage()),
);

// Chaining: validate then decode
$data = Json::validate($input)
    ->flatMap(fn() => Json::decode($input));

// Chaining: decode then encode (round-trip transform)
$pretty = Json::decode($compact)
    ->flatMap(fn(mixed $data) => Json::encode($data, \JSON_PRETTY_PRINT));

// Cross-module: read file then decode JSON
$config = File::withOpen('/etc/app/config.json', fn(File $f): Result =>
    $f->readAll()
        ->map(fn(Str $s) => $s->toString())
        ->flatMap(fn(string $json) => Json::decode($json))
);

// mapErr to normalize error types
$data = Json::decode($input)
    ->mapErr(fn(JsonDecodingError $e) => new \RuntimeException('Invalid config: ' . $e->getMessage()));
```
