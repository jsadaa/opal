# Result

`Result<T, E>` is either a success, `Ok(value)`, or a failure, `Err(error)`. Opal returns it for every failure the caller is expected to handle; [the design notes](./design.md#throw-or-return-a-result) say what throws instead.

`T` and `E` are covariant, and `Result::ok()` returns `Result<T, never>`, `Result::err()` `Result<never, E>`: both fit a declared `Result<T, E>` without a cast.

Prefer `match()`, `unwrapOr()` or `unwrapOrElse()` to `unwrap()`. Keep `unwrap()` for cases where `Err` is a bug. Prefer specific error classes to strings or `\Exception`.

## Create

| Method                        | Returns                 | Notes                                               |
| ----------------------------- | ----------------------- | --------------------------------------------------- |
| `Result::ok(T $value)`        | `Result<T, never>`      |                                                     |
| `Result::err(E $error)`       | `Result<never, E>`      |                                                     |
| `Result::from(callable(): T)` | `Result<T, \Throwable>` | `Err` holds any `Throwable` thrown by the callback. |

## Check and extract

| Method                                           | Returns | Notes                          |
| ------------------------------------------------ | ------- | ------------------------------ |
| `isOk()`, `isErr()`                              | `bool`  |                                |
| `isOkAnd(callable(T): bool)`                     | `bool`  | `false` on `Err`.              |
| `isErrAnd(callable(E): bool)`                    | `bool`  | `false` on `Ok`.               |
| `match(callable(T): U $ok, callable(E): V $err)` | `U\|V`  |                                |
| `unwrap()`                                       | `T`     | Throws `UnwrapError` on `Err`. |
| `unwrapErr()`                                    | `E`     | Throws `UnwrapError` on `Ok`.  |
| `unwrapOr(T $default)`                           | `T`     |                                |
| `unwrapOrElse(callable(): T)`                    | `T`     | Lazy `unwrapOr()`.             |

## Transform

| Method                                      | Returns           | Notes                                                                                                                                 |
| ------------------------------------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `map(callable(T): U)`                       | `Result<U, E>`    |                                                                                                                                       |
| `mapErr(callable(E): F)`                    | `Result<T, F>`    |                                                                                                                                       |
| `mapOr(callable(T): U, U $default)`         | `U`               |                                                                                                                                       |
| `mapOrElse(callable(T): U, callable(E): U)` | `U`               | The second callback receives the error.                                                                                               |
| `flatMap(callable(T): Result<U, F>)`        | `Result<U, E\|F>` | For a callback that returns a Result. A chain stops at the first `Err`; the error types add up.                                       |
| `flatten()`                                 | `Result<T, E>`    | `Ok(Ok(x))` gives `Ok(x)`; `Ok(Err(e))` and `Err(Err(e))` give `Err(e)`. An `Err` never becomes `Ok`: `Err(Ok(x))` is returned as is. |
| `inspect(callable(T): void)`                | `Result<T, E>`    | Runs the callback on `Ok`, returns the Result unchanged.                                                                              |
| `inspectErr(callable(E): void)`             | `Result<T, E>`    | Same on `Err`.                                                                                                                        |
| `or(Result<T, E> $other)`                   | `Result<T, E>`    | `$other` if `Err`.                                                                                                                    |
| `orElse(callable(E): Result<T, F>)`         | `Result<T, F>`    | Lazy `or()`; the callback receives the error.                                                                                         |
| `toOption()`                                | `Option<T>`       | Drops the error.                                                                                                                      |

`Option::toResult()` goes the other way.

## Examples

Validate input step by step, then handle both outcomes:

```php
use Opal\Io\IO;
use Opal\Result\Result;
use Opal\Type\Str;

Str::from($input)
    ->parseInt() // Result<int, ParseError>
    ->flatMap(fn(int $n) => $n >= 1 && $n <= 65535
        ? Result::ok($n)
        : Result::err(new InvalidPort($n)),
    )
    ->map(fn(int $port) => "http://localhost:{$port}")
    ->match(
        fn(string $url) => IO::println('Listening on {}', $url),
        fn(\Throwable $e) => IO::eprintln('Invalid port: {}', $e->getMessage()),
    );
```

Read a file, fall back to a default one, decode it:

```php
use Opal\Filesystem\File;
use Opal\Json\Json;

$config = File::readString('config.json')
    ->orElse(fn() => File::readString('config.default.json'))
    ->flatMap(Json::decode(...)); // Result<mixed, FileNotFound|InvalidFileType|ReadFailed|JsonDecodingError>
```

Convert errors at a layer boundary and log them:

```php
$settings = Json::decode($raw)
    ->mapErr(fn(JsonDecodingError $e) => new ConfigError($e->getMessage()))
    ->inspectErr(fn(ConfigError $e) => $logger->error($e->getMessage()));
```

Wrap code that throws:

```php
$rows = Result::from(fn() => $pdo->query('SELECT id FROM users')->fetchAll()); // Result<array, \Throwable>
```

Keep the successful results of a batch:

```php
use Opal\Collection\Sequence;

$users = Sequence::of(1, 2, 3)
    ->map(fn(int $id) => $repo->load($id))       // Sequence<Result<User, UserNotFound>>
    ->filterMap(fn(Result $r) => $r->toOption()); // Sequence<User>
```
