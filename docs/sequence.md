# Sequence

`Sequence<T>` is an ordered, immutable list. Every method returns a new Sequence and leaves the original as is. It implements `Countable` and `IteratorAggregate`, so `count($seq)` and `foreach` work.

The element type is checked by Psalm only, not at runtime: keep a Sequence to one type.

## Create

| Method | Returns | Notes |
| --- | --- | --- |
| `Sequence::of(T ...$items)` | `Sequence<T>` | |
| `Sequence::fromArray(array<T> $items)` | `Sequence<T>` | Drops the keys. Faster than `of(...$items)` on large arrays. |
| `Sequence::new()` | `Sequence<T>` | Empty. |

## Read

| Method | Returns | Notes |
| --- | --- | --- |
| `size()` | `int` | Same as `count($seq)`. |
| `isEmpty()` | `bool` | |
| `get(int $i)` | `Option<T>` | `None` if out of bounds. |
| `first()`, `last()` | `Option<T>` | `None` if empty. |
| `find(callable(T): bool)` | `Option<T>` | First match. |
| `findMap(callable(T): Option<U>)` | `Option<U>` | First `Some` returned by the callback. |
| `indexOf(mixed $x)` | `Option<int>` | First element `=== $x`. |
| `contains(T $x)` | `bool` | Compares with `===`. |
| `all(callable(T): bool)`, `any(...)` | `bool` | |
| `eq(Sequence<T> $other)` | `bool` | Same elements in the same order, compared with `===`. |
| `fold(callable(U, T): U, U $initial)` | `U` | |
| `forEach(callable(T): void)` | `void` | For side effects. |
| `toArray()` | `array<int, T>` | |
| `toSet()` | `Set<T>` | Drops duplicates. |

## Transform

| Method | Returns | Notes |
| --- | --- | --- |
| `map(callable(T): U)` | `Sequence<U>` | |
| `filter(callable(T): bool)` | `Sequence<T>` | |
| `filterMap(callable(T): Option<U>)` | `Sequence<U>` | Keeps the `Some` values. |
| `flatMap(callable(T): iterable<U>)` | `Sequence<U>` | `map()` then `flatten()`. |
| `flatten()` | `Sequence<U>` | On a Sequence of Sequences or other iterables. Flattens one level. |
| `reverse()` | `Sequence<T>` | |
| `sort()` | `Sequence<T>` | Numeric order for int and float, string order for strings, PHP order otherwise. The type of the first element decides. |
| `sortBy(callable(T, T): int)` | `Sequence<T>` | Comparator as for `usort()`. |
| `unique()` | `Sequence<T>` | Keeps the first occurrence. Compares like [`Map`](./map.md) keys: scalars by type and value (`1`, `'1'` and `true` differ, all `NAN` values are one), arrays by value, objects by identity. |

## Slice and combine

| Method | Returns | Notes |
| --- | --- | --- |
| `take(int $n)` | `Sequence<T>` | The first `$n` elements. |
| `skip(int $n)` | `Sequence<T>` | All but the first `$n` elements. |
| `truncate(int $n)` | `Sequence<T>` | Same as `take($n)`. |
| `takeWhile(callable(T): bool)` | `Sequence<T>` | Elements before the first one that fails the predicate. |
| `skipWhile(callable(T): bool)` | `Sequence<T>` | Elements from the first one that fails the predicate. |
| `chunk(int $size)` | `Sequence<Sequence<T>>` | The last chunk may be shorter. |
| `windows(int $size)` | `Sequence<Sequence<T>>` | Overlapping windows. Empty if `size() < $size`. |
| `partition(callable(T): bool)` | `Pair<Sequence<T>, Sequence<T>>` | `first()` holds the matching elements, `second()` the others. |
| `zip(Sequence<U> $other)` | `Sequence<Pair<T, U>>` | Stops at the end of the shorter one. |
| `append(Sequence<T> $other)` | `Sequence<T>` | |

## Change

| Method | Returns | Notes |
| --- | --- | --- |
| `add(T $x)` | `Sequence<T>` | At the end. |
| `insertAt(int $i, T $x)` | `Sequence<T>` | `$i = size()` appends. Unchanged if `$i` is outside `[0, size()]`. |
| `removeAt(int $i)` | `Sequence<T>` | Unchanged if out of bounds. |
| `swap(int $a, int $b)` | `Result<Sequence<T>, IndexOutOfBounds>` | `Err` if an index is out of bounds. |
| `resize(int $n, T $fill)` | `Sequence<T>` | Truncates to `$n`, or pads with `$fill`. |
| `clear()` | `Sequence<T>` | Empty. |

## Examples

Filter, transform and deduplicate:

```php
use Opal\Collection\Sequence;

$emails = Sequence::fromArray($users)
    ->filter(fn(User $u) => $u->isActive())
    ->map(fn(User $u) => $u->email())
    ->unique()
    ->sort();
```

Turn a missing element into an error:

```php
$admin = Sequence::fromArray($users)
    ->find(fn(User $u) => $u->isAdmin())                 // Option<User>
    ->toResult(new \RuntimeException('No admin found')); // Result<User, RuntimeException>
```

Insert rows by batches of 500:

```php
Sequence::fromArray($rows)
    ->chunk(500)
    ->forEach(fn(Sequence $batch) => $db->insertMany($batch->toArray()));
```

Moving average over three readings:

```php
$averages = Sequence::of(10.0, 12.0, 11.0, 15.0, 14.0)
    ->windows(3)
    ->map(fn(Sequence $w) => $w->fold(fn(float $sum, float $v) => $sum + $v, 0.0) / $w->size());
// Sequence [11.0, 12.666…, 13.333…]
```

Split and pair:

```php
$parity = Sequence::of(1, 2, 3, 4, 5, 6)->partition(fn(int $n) => $n % 2 === 0);
$parity->first();  // Sequence [2, 4, 6]
$parity->second(); // Sequence [1, 3, 5]

Sequence::of('Alice', 'Bob')->zip(Sequence::of(95, 78));
// Sequence [Pair('Alice', 95), Pair('Bob', 78)]
```
