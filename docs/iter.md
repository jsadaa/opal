# Iter

`Iter<T>` is a lazy sequence. `map()`, `filter()` and the other transformations only describe steps; a terminal operation, such as `collect()`, `fold()` or `foreach`, runs them from the source, one element at a time. Each run starts again from the source, as `Command::run()` starts the process again. It implements `IteratorAggregate`, not `Countable`.

The element type is checked by Psalm only, not at runtime. `T` is covariant: an `Iter<int>` fits a declared `Iter<int|string>`.

Use a [`Sequence`](./sequence.md) for a value in memory, an Iter for a stream, a large volume or an early stop: an Iter keeps no intermediate copy and stops pulling from its source once it has its answer. Over a whole traversal, it is slower than a Sequence.

## Create

| Method                                                     | Returns     | Notes                                                                                                                |
| ---------------------------------------------------------- | ----------- | -------------------------------------------------------------------------------------------------------------------- |
| `Iter::of(T ...$items)`                                    | `Iter<T>`   |                                                                                                                      |
| `Iter::fromArray(array<T> $items)`                         | `Iter<T>`   | Drops the keys.                                                                                                      |
| `Iter::fromGenerator(callable(): iterable<T> $f)`          | `Iter<T>`   | Calls `$f` at each run: pass a generator function, not a generator. Its `finally` blocks run when a run stops early. |
| `Iter::new()`                                              | `Iter<T>`   | Empty.                                                                                                               |
| `Iter::range(int $start, int $end, int $step = 1)`         | `Iter<int>` | From `$start` up to `$end`, excluded. Empty if `$start >= $end`. `$step` is at least 1.                              |
| `Iter::repeat(T $x)`                                       | `Iter<T>`   | Infinite: bound it with `take()` or `takeWhile()`.                                                                   |
| `Iter::successors(callable(T): Option<T> $next, T $first)` | `Iter<T>`   | `$first`, then `$next` of each element, until `$next` returns `None`.                                                |

## Transform

| Method                              | Returns   | Notes                                                                 |
| ----------------------------------- | --------- | --------------------------------------------------------------------- |
| `map(callable(T): U)`               | `Iter<U>` |                                                                       |
| `filter(callable(T): bool)`         | `Iter<T>` |                                                                       |
| `filterMap(callable(T): Option<U>)` | `Iter<U>` | Keeps the `Some` values.                                              |
| `flatMap(callable(T): iterable<U>)` | `Iter<U>` |                                                                       |
| `flatten()`                         | `Iter<U>` | On an `Iter<iterable<U>>` only, checked by Psalm. Flattens one level. |
| `inspect(callable(T): void)`        | `Iter<T>` | Calls the callback as each element goes through, at each run.         |

## Slice and combine

| Method                         | Returns             | Notes                                                                        |
| ------------------------------ | ------------------- | ---------------------------------------------------------------------------- |
| `take(int $n)`                 | `Iter<T>`           | Pulls at most `$n` elements from the source.                                 |
| `skip(int $n)`                 | `Iter<T>`           | All but the first `$n` elements.                                             |
| `takeWhile(callable(T): bool)` | `Iter<T>`           | Elements before the first one that fails the predicate; stops pulling there. |
| `skipWhile(callable(T): bool)` | `Iter<T>`           | Elements from the first one that fails the predicate.                        |
| `chunk(int $size)`             | `Iter<Sequence<T>>` | The last chunk may be shorter.                                               |
| `zip(Iter<U> $other)`          | `Iter<Pair<T, U>>`  | Stops at the end of the shorter one.                                         |
| `append(Iter<T> $other)`       | `Iter<T>`           | Runs `$other` once this Iter is done.                                        |

## Run

Each method below runs the Iter from its source, and so does `foreach`, where `break` stops the source. `tryCollect()`, `find()`, `findMap()`, `any()`, `all()` and `first()` stop at their answer; the others go through the whole Iter and never return on an infinite one.

| Method                                | Returns                  | Notes                                                                                                    |
| ------------------------------------- | ------------------------ | -------------------------------------------------------------------------------------------------------- |
| `collect()`                           | `Sequence<T>`            |                                                                                                          |
| `collectSet()`                        | `Set<T>`                 | Drops duplicates.                                                                                        |
| `collectMap()`                        | `Map<K, V>`              | On an `Iter<Pair<K, V>>` only, checked by Psalm. A later pair replaces an earlier one with the same key. |
| `tryCollect()`                        | `Result<Sequence<U>, E>` | On an `Iter<Result<U, E>>` only, checked by Psalm. The first `Err`, or `Ok` with the values.             |
| `fold(callable(U, T): U, U $initial)` | `U`                      |                                                                                                          |
| `forEach(callable(T): void)`          | `void`                   | For side effects.                                                                                        |
| `find(callable(T): bool)`             | `Option<T>`              | First match.                                                                                             |
| `findMap(callable(T): Option<U>)`     | `Option<U>`              | First `Some` returned by the callback.                                                                   |
| `all(callable(T): bool)`, `any(...)`  | `bool`                   |                                                                                                          |
| `first()`, `last()`                   | `Option<T>`              | `None` if empty.                                                                                         |
| `count()`                             | `int`                    |                                                                                                          |

## Examples

Read a paginated API until 50 published items, fetching only the pages needed:

```php
use Opal\Collection\Iter;

$items = Iter::fromGenerator(function() use ($api) {
    for ($page = 1;; $page++) {
        $batch = $api->fetchPage($page); // [] after the last page

        if ($batch === []) {
            return;
        }

        yield from $batch;
    }
});

$published = $items
    ->filter(fn(Item $item) => $item->isPublished())
    ->take(50)
    ->collect();
```

Generate until a condition, from an infinite source:

```php
use Opal\Option\Option;

Iter::successors(fn(int $n) => Option::some($n * 2), 1)
    ->skipWhile(fn(int $n) => $n < 1000)
    ->take(3)
    ->collect(); // Sequence [1024, 2048, 4096]
```

Parse a list, stopping at the first error:

```php
use Opal\Type\Str;

$ports = Iter::fromArray(['8080', 'http', '8443'])
    ->map(Str::from(...))
    ->map(fn(Str $s) => $s->parseInt())
    ->tryCollect(); // Err(ParseError): '8443' is never parsed
```

Each run starts again from the source:

```php
$iter = Iter::fromGenerator(function() {
    echo "run\n";
    yield 1;
    yield 2;
});

$iter->count();   // 2, prints "run"
$iter->collect(); // Sequence [1, 2], prints "run" again
```

Chain several steps on a Map in one pass, without intermediate Maps:

```php
use Opal\Collection\Pair;

$toOrder = $stock // Map<string, int>
    ->toIter()
    ->filter(fn(Pair $p) => $p->second() < 10)
    ->map(fn(Pair $p) => Pair::of($p->first(), 10 - $p->second()))
    ->collectMap(); // Map<string, int>
```
