# Option

`Option<T>` represents a value that may or may not exist: `Some(value)` or `None`. It replaces `null` with an explicit type that the caller must handle.

## Table of Contents

- [Creation](#creation)
- [Pattern Matching](#pattern-matching)
- [Value Extraction](#value-extraction)
- [Transformation](#transformation)
- [Composition](#composition)
- [Bridging to Result](#bridging-to-result)
- [Best Practices](#best-practices)

## Creation

### Some / None

```php
$some = Option::some(42);
$none = Option::none();
```

### From Nullable

The bridge between PHP's nullable types and Option.

```php
$user = $repo->findById($id);          // ?User
$option = Option::from($user);          // Option<User>

// null becomes None
Option::from(null);                     // Option::none()
```

## Pattern Matching

### match()

Forces you to handle both cases — the safest way to consume an Option.

```php
$greeting = $repo->findUser($id)->match(
    fn(User $u) => "Hello, {$u->getName()}",
    fn() => 'Hello, Guest',
);
```

### Predicates

```php
// Is the cached entry present and still valid?
$cached->isSomeAnd(fn(CacheEntry $e) => !$e->isExpired());

// A rate limit is OK if not set (unlimited) or not exceeded
$limit->isNoneOr(fn(int $max) => $requestCount < $max);
```

## Value Extraction

```php
// Throws UnwrapError if None — use only when you're certain
$value = $option->unwrap();

// Safe extraction with a default
$name = $option->unwrapOr('Guest');

// Lazy default — computed only if None
$name = $option->unwrapOrElse(fn() => fetchDefaultName());
```

> [!TIP]
> Prefer `match()`, `unwrapOr()`, or `unwrapOrElse()` over `unwrap()`. Reserve `unwrap()` for cases where `None` is a programming error.

## Transformation

### map()

Transforms the inner value. If `None`, the mapper is never called.

```php
$upper = $repo
    ->findUser($id)
    ->map(fn(User $user) => $user->getEmail())
    ->map(fn(Str $email) => $email->toUppercase());
// Some("ALICE@EXAMPLE.COM") or None
```

### mapOr() / mapOrElse()

Transform and extract in one step.

```php
$display = $user->mapOr(
    fn(User $u) => $u->getName(),
    'Anonymous',
);
```

### filter()

Keeps `Some` only if the predicate holds, otherwise becomes `None`.

```php
$adult = $user->filter(fn(User $u) => $u->getAge() >= 18);
```

### flatten()

Unwraps one level of nesting: `Option<Option<T>>` becomes `Option<T>`.

```php
$nested = Option::some(Option::some(42));
$flat = $nested->flatten(); // Some(42)
```

### inspect()

Executes a side effect without changing the Option. Useful for logging.

```php
$user->inspect(fn(User $u) => $logger->info("Found user {$u->getId()}"));
```

## Composition

### flatMap()

Chains operations that themselves return `Option`. Unlike `map()`, avoids nested `Option<Option<T>>`.

```php
// map would produce Option<Option<string>> — not what we want
// flatMap produces Option<string>
$email = $repo
    ->findUser($id) // Option<User>
    ->flatMap(fn(User $user) => $user->getVerifiedEmail()); // Option<string>
```

Use `flatMap()` when the callback returns an `Option`. Use `map()` when it returns a plain value.

### or() / orElse()

Provide a fallback when `None`.

```php
// Eager: alternative is evaluated immediately
$config->get('port')->or(Option::some(8080));

// Lazy: alternative is computed only if needed
$config->get('port')->orElse(fn() => $envConfig->get('PORT'));
```

### Chaining across modules

```php
// Each step may fail — flatMap propagates None automatically
$port = loadConfig() // Option<Config>
    ->flatMap(fn(Config $config) => $config->getSection('server')) // Option<Section>
    ->flatMap(fn(Section $section) => $section->getValue('port')) // Option<string>
    ->flatMap(fn(string $value) => Str::of($value)
        ->parseInt() // Result<int, ParseError>
        ->toOption(), // Option<int>
    )
    ->unwrapOr(8080);
```

### Working with collections

`filterMap` on `Sequence` combines filter + map using `Option`:

```php
$activeEmails = Sequence::ofArray($users)->filterMap(fn(User $u) =>
    Option::some($u)
        ->filter(fn(User $user) => $user->isActive())
        ->map(fn(User $user) => $user->getEmail()),
);
```

## Bridging to Result

When absence is an error, convert with `toResult()`:

```php
$user = $repo
    ->findUser($id)
    ->toResult(new UserNotFound($id));  // Result<User, UserNotFound>

// Lazy error construction
$user = $repo
    ->findUser($id)
    ->toResultOrElse(fn() => new UserNotFound($id));
```

The reverse — `Result` to `Option` — drops the error:

```php
$content = File::withOpen('/optional.txt', fn(File $f): Result => $f->readAll())
    ->toOption(); // Some(Str) or None — error discarded
```

## Best Practices

**Do:**

- Use `match()` to handle both cases explicitly
- Use `unwrapOr()` for safe defaults
- Use `flatMap()` when chaining operations that return `Option`
- Use `toResult()` when absence should become an error

**Avoid:**

- `unwrap()` unless `None` is a bug
- Option for error handling (use `Result` for operations that fail with a reason)
- Deeply nested chains — if you're nesting more than 3-4 levels, consider extracting a function
