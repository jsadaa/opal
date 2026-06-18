# Result

`Result<T, E>` represents either success (`Ok<T>`) or failure (`Err<E>`). It makes error handling explicit and composable — errors propagate through pipelines instead of unwinding the stack.

## Table of Contents

- [Creation](#creation)
- [Pattern Matching](#pattern-matching)
- [Value Extraction](#value-extraction)
- [Transformation](#transformation)
- [Composition](#composition)
- [Bridging to Option](#bridging-to-option)
- [Best Practices](#best-practices)

## Creation

### Ok / Err

```php
$ok = Result::ok(42);
$err = Result::err(new NotFoundException('User not found'));
```

### From Callable

The bridge between PHP's exception-based error handling and Result. Catches any `Throwable` and wraps it in `Err`.

```php
$result = Result::from(fn() => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
// Result<array, \JsonException>

// Chain with other Result operations
$name = Result::from(fn() => $pdo->query('SELECT name FROM users LIMIT 1'))
    ->map(fn(\PDOStatement $stmt) => $stmt->fetchColumn());
```

## Pattern Matching

### match()

Forces you to handle both cases — the safest way to consume a Result.

```php
$result->match(
    fn(User $user) => "Found: {$user->getName()}",
    fn(\Throwable $e) => "Error: {$e->getMessage()}",
);
```

### Predicates

```php
$result->isOk();                                    // bool
$result->isErr();                                   // bool
$result->isOkAnd(fn(int $n) => $n > 0);             // true only if Ok AND predicate holds
$result->isErrAnd(fn($e) => $e instanceof Timeout); // true only if Err AND predicate holds
```

## Value Extraction

```php
// Throws UnwrapError if Err — use only when you're certain
$value = $result->unwrap();
$error = $result->unwrapErr();

// Safe extraction with a default
$port = $result->unwrapOr(3000);

// Lazy default — computed only if Err
$port = $result->unwrapOrElse(fn() => computeDefault());
```

> [!TIP]
> Prefer `match()`, `unwrapOr()`, or `unwrapOrElse()` over `unwrap()`. Reserve `unwrap()` for cases where `Err` is a programming error.

## Transformation

### map() / mapErr()

`map()` transforms the success value; `mapErr()` transforms the error. Neither is called on the wrong variant.

```php
$doubled = Result::ok(21)->map(fn(int $n) => $n * 2); // Ok(42)

// Normalize error types across layers
$result = Json::decode($input)
    ->mapErr(fn(JsonDecodingError $e) => new AppError('Invalid config: ' . $e->getMessage()));
```

### mapOr() / mapOrElse()

Transform and extract in one step.

```php
$length = $result->mapOr(fn(string $s) => strlen($s), 0);

// mapOrElse: the fallback receives the error
$message = $result->mapOrElse(
    fn(User $u) => "Welcome, {$u->getName()}",
    fn($error) => "Error: {$error->getMessage()}",
);
```

### flatten()

Unwraps one level of nesting: `Result<Result<T, E>, E>` becomes `Result<T, E>`.

```php
$nested = Result::ok(Result::ok(42));
$flat = $nested->flatten(); // Ok(42)
```

### inspect() / inspectErr()

Execute a side effect without changing the Result. Useful for logging.

```php
$result
    ->inspect(fn(User $user) => $logger->info("Found user {$user->getId()}"))
    ->inspectErr(fn($e) => $logger->error("Lookup failed: {$e->getMessage()}"));
```

## Composition

### flatMap() — Railway-Oriented Programming

The core of composing failable operations. If any step returns `Err`, all subsequent steps are skipped — like Rust's `?` operator.

```php
// Without flatMap: deeply nested
$result = validateUsername($input)
    ->match(fn($name) => validateEmail($email)
        ->match(
            fn($email) => Result::ok(['name' => $name, 'email' => $email]),
            fn($e) => Result::err($e),
        ),
    fn($e) => Result::err($e),
);

// With flatMap: flat pipeline
$result = validateUsername($input)
    ->flatMap(fn(string $name) => validateEmail($email)
        ->map(fn(string $email) => ['name' => $name, 'email' => $email]),
    );
```

Use `flatMap()` when the callback returns a `Result`. Use `map()` when it returns a plain value.

**Arithmetic chaining:**

```php
// Each division can fail — the chain short-circuits at the first Err
$result = Integer::of(100)
    ->div(2)                                    // Result::ok(Integer(50))
    ->flatMap(fn(Integer $n) => $n->div(5))     // Result::ok(Integer(10))
    ->flatMap(fn(Integer $n) => $n->div(0));    // Result::err(DivisionByZero)
```

**File operations pipeline:**

```php
$result = File::withCreate(
    '/path/to/config.json',
    fn(File $file): Result => $file
        ->write('{"debug": true}')
        ->flatMap(fn(int $bytes) => $file->setPermissions(Permissions::of(0644))),
);
```

**Input validation pipeline:**

```php
$result = Str::of($userInput)
    ->parseInt() // Result<int, ParseError>
    ->flatMap(fn(int $n) => $n > 0
        ? Result::ok($n)
        : Result::err('Must be positive'),
    )
    ->flatMap(fn(int $n) => $n <= 100
        ? Result::ok($n)
        : Result::err('Must be at most 100'),
    );

$result->match(
    fn(int $value) => IO::println('Valid: {}', $value),
    fn($error) => IO::eprintln('Invalid: {}', $error),
);
```

### or() / orElse()

Provide a fallback when `Err`.

```php
// Fallback chain: try primary, then secondary, then default
$config = File::withOpen('config.json', fn(File $file): Result => $file->readAll())
    ->orElse(fn() => File::withOpen('config.default.json', fn(File $file): Result => $file->readAll()))
    ->orElse(fn() => Result::ok(Str::of('{}')));
```

### Working with collections

```php
$ids = Sequence::of(1, 2, 3, 4);

// Find users, keep only successful lookups
$users = $ids
    ->map(fn(int $id) => findUser($id)) // Sequence<Result<User, Error>>
    ->filter(fn(Result $result) => $result->isOk())
    ->map(fn(Result $result) => $result->unwrap());
```

## Bridging to Option

Drop the error and keep only presence/absence:

```php
$option = $result->toOption(); // Ok(42) -> Some(42), Err(...) -> None
```

The reverse — `Option` to `Result` — is `toResult()` on Option (see [Option docs](./option.md#bridging-to-result)).

## Best Practices

**Do:**

- Use `Result` for operations that can fail with a reason
- Make error types specific and informative
- Use `match()` to handle both paths explicitly
- Use `flatMap()` to chain failable operations
- Use `mapErr()` to normalize error types at layer boundaries

**Avoid:**

- `unwrap()` unless `Err` is a bug
- Overly generic error types (`string`, `\Exception`) — typed errors are more useful
- Converting exceptions to `Result` when exceptions are the right tool (see [Design: When to Throw](./design.md#when-to-throw-vs-when-to-return-result))
