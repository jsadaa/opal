# Option

`Option<T>` holds either a value, `Some(value)`, or nothing, `None`. Use it instead of `null` for a value that may be missing. When the absence has a reason the caller needs, use [`Result`](./result.md).

`T` is covariant, and `Option::none()` returns `Option<never>`: it fits a declared `Option<T>` without a cast.

Prefer `match()`, `unwrapOr()` or `unwrapOrElse()` to `unwrap()`. Keep `unwrap()` for cases where `None` is a bug.

## Create

| Method                    | Returns         | Notes                         |
| ------------------------- | --------------- | ----------------------------- |
| `Option::some(T $value)`  | `Option<T>`     |                               |
| `Option::none()`          | `Option<never>` |                               |
| `Option::from(?T $value)` | `Option<T>`     | `None` if `$value` is `null`. |

## Check and extract

| Method                                             | Returns | Notes                           |
| -------------------------------------------------- | ------- | ------------------------------- |
| `isSome()`, `isNone()`                             | `bool`  |                                 |
| `isSomeAnd(callable(T): bool)`                     | `bool`  | `false` on `None`.              |
| `isNoneOr(callable(T): bool)`                      | `bool`  | `true` on `None`.               |
| `match(callable(T): U $some, callable(): U $none)` | `U`     |                                 |
| `unwrap()`                                         | `T`     | Throws `UnwrapError` on `None`. |
| `unwrapOr(T $default)`                             | `T`     |                                 |
| `unwrapOrElse(callable(): T)`                      | `T`     | Lazy `unwrapOr()`.              |

## Transform

| Method                                     | Returns        | Notes                                                                          |
| ------------------------------------------ | -------------- | ------------------------------------------------------------------------------ |
| `map(callable(T): U)`                      | `Option<U>`    |                                                                                |
| `mapOr(callable(T): U, U $default)`        | `U`            |                                                                                |
| `mapOrElse(callable(T): U, callable(): U)` | `U`            | Lazy `mapOr()`.                                                                |
| `flatMap(callable(T): Option<U>)`          | `Option<U>`    | For a callback that returns an Option. `map()` would give `Option<Option<U>>`. |
| `filter(callable(T): bool)`                | `Option<T>`    | `None` if the predicate fails.                                                 |
| `flatten()`                                | `Option<T>`    | `Option<Option<T>>` to `Option<T>`.                                            |
| `inspect(callable(T): void)`               | `Option<T>`    | Runs the callback on `Some`, returns the Option unchanged.                     |
| `or(Option<T> $other)`                     | `Option<T>`    | `$other` if `None`.                                                            |
| `orElse(callable(): Option<T>)`            | `Option<T>`    | Lazy `or()`.                                                                   |
| `toResult(E $error)`                       | `Result<T, E>` | `Err($error)` if `None`.                                                       |
| `toResultOrElse(callable(): E)`            | `Result<T, E>` | Lazy `toResult()`.                                                             |

`Result::toOption()` goes the other way and drops the error.

## Examples

Wrap a nullable return and handle both cases:

```php
use Opal\Option\Option;

$greeting = Option::from($repo->findById($id)) // ?User to Option<User>
    ->map(fn(User $u) => $u->name())
    ->match(
        fn(string $name) => "Hello, {$name}",
        fn() => 'Hello, guest',
    );
```

Chain steps that may each be missing:

```php
use Opal\Type\Str;

$port = $env
    ->get('PORT') // Map<string, string>::get() returns Option<string>
    ->flatMap(fn(string $value) => Str::from($value)
        ->parseInt()
        ->toOption())
    ->filter(fn(int $port) => $port >= 1 && $port <= 65535)
    ->unwrapOr(8080);
```

Fall back to another source, then to a default:

```php
$locale = $user
    ->preferredLocale() // Option<string>
    ->orElse(fn() => $request->acceptLanguage())
    ->unwrapOr('en');
```

Turn a missing value into an error:

```php
$user = $repo
    ->find($id) // Option<User>
    ->toResultOrElse(fn() => new UserNotFound($id)); // Result<User, UserNotFound>
```

Test the value without extracting it:

```php
$cached->isSomeAnd(fn(CacheEntry $e) => !$e->isExpired());
$limit->isNoneOr(fn(int $max) => $requests < $max); // no limit set, or not reached
```
