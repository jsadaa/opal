# Json

`json_encode()`, `json_decode()` and `json_validate()` returning a `Result` instead of throwing or returning `false`. `encode()` and `decode()` add `JSON_THROW_ON_ERROR` to `$flags`, so you do not need to pass it. `$depth` is an `int<1, 2147483647>`, 512 by default.

| Method                                                                | Returns                             | Notes                                                                                                  |
| --------------------------------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `Json::encode(mixed $data, int $flags = 0, int $depth = 512)`         | `Result<string, JsonEncodingError>` | A `Str` is encoded as a string.                                                                        |
| `Json::encodeToStr(mixed $data, int $flags = 0, int $depth = 512)`    | `Result<Str, JsonEncodingError>`    | Same, as a `Str`.                                                                                      |
| `Json::decode(string\|Str $json, int $flags = 0, int $depth = 512)`   | `Result<mixed, JsonDecodingError>`  | Objects become associative arrays.                                                                     |
| `Json::validate(string\|Str $json, int $flags = 0, int $depth = 512)` | `Result<Unit, JsonValidationError>` | Checks without decoding, so without building the value. `$flags` is `0` or `JSON_INVALID_UTF8_IGNORE`. |

## Examples

```php
use Opal\Json\Json;

Json::encode(['name' => 'Alice', 'age' => 30]);           // Ok('{"name":"Alice","age":30}')
Json::encode(['html' => '<p>'], \JSON_HEX_TAG);           // Ok('{"html":"\u003Cp\u003E"}')
Json::encode(['handle' => fopen('php://memory', 'r')]);   // Err(JsonEncodingError)

Json::decode('{"scores":[10,20]}');                        // Ok(['scores' => [10, 20]])
Json::decode('{not valid}');                               // Err(JsonDecodingError)

Json::validate($payload)->isOk();
```

Decode a file, then read a field:

```php
use Opal\Filesystem\File;

$port = File::readString('/etc/app/config.json')
    ->flatMap(Json::decode(...))
    ->map(fn(array $config) => $config['port'] ?? 8080);
```
