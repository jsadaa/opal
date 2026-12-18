# Set

`Set<T>` is an immutable collection of unique values with O(1) membership tests. Every method returns a new Set. It implements `Countable` and `IteratorAggregate`, and iterates in insertion order; adding a value already present does not move it.

Values compare like [`Map`](./map.md) keys: scalars and arrays by value, objects by identity. The element type is checked by Psalm only, not at runtime.

## Create

| Method                             | Returns  | Notes                      |
| ---------------------------------- | -------- | -------------------------- |
| `Set::of(T ...$values)`            | `Set<T>` | Drops duplicates.          |
| `Set::fromArray(array<T> $values)` | `Set<T>` | Drops duplicates and keys. |
| `Set::new()`                       | `Set<T>` | Empty.                     |

## Read

| Method                                | Returns       | Notes                                 |
| ------------------------------------- | ------------- | ------------------------------------- |
| `size()`                              | `int`         | Same as `count($set)`.                |
| `isEmpty()`                           | `bool`        |                                       |
| `contains(T $x)`                      | `bool`        |                                       |
| `all(callable(T): bool)`, `any(...)`  | `bool`        |                                       |
| `eq(Set<T> $other)`                   | `bool`        | Same elements. Order does not matter. |
| `isSubset(Set<T> $other)`             | `bool`        | Every element is in `$other`.         |
| `isSuperset(Set<T> $other)`           | `bool`        | Every element of `$other` is here.    |
| `isDisjoint(Set<T> $other)`           | `bool`        | No element in common.                 |
| `fold(callable(U, T): U, U $initial)` | `U`           |                                       |
| `forEach(callable(T): void)`          | `void`        | For side effects.                     |
| `toArray()`                           | `array<T>`    |                                       |
| `toSequence()`                        | `Sequence<T>` |                                       |
| `toIter()`                            | `Iter<T>`     |                                       |

## Change and combine

| Method                              | Returns  | Notes                                                      |
| ----------------------------------- | -------- | ---------------------------------------------------------- |
| `add(T $x)`                         | `Set<T>` | Unchanged if `$x` is already there.                        |
| `remove(T $x)`                      | `Set<T>` |                                                            |
| `append(Set<T> $other)`             | `Set<T>` | Union.                                                     |
| `intersection(Set<T> $other)`       | `Set<T>` |                                                            |
| `difference(Set<T> $other)`         | `Set<T>` | Elements not in `$other`.                                  |
| `map(callable(T): U)`               | `Set<U>` | Values mapped to the same result merge.                    |
| `filter(callable(T): bool)`         | `Set<T>` |                                                            |
| `filterMap(callable(T): Option<U>)` | `Set<U>` | Keeps the `Some` values.                                   |
| `flatMap(callable(T): iterable<U>)` | `Set<U>` |                                                            |
| `flatten()`                         | `Set<U>` | On a Set of arrays or other iterables. Flattens one level. |
| `clear()`                           | `Set<T>` | Empty.                                                     |

## Examples

Deduplicate, then test membership:

```php
use Opal\Collection\Set;

$tags = Set::fromArray(['php', 'rust', 'php']); // Set { 'php', 'rust' }
$tags->contains('php');                         // true
```

Compare permissions:

```php
$required = Set::of('read', 'write');
$granted = Set::of('read');

$required->difference($granted);   // Set { 'write' }
$granted->intersection($required); // Set { 'read' }
$granted->isSubset($required);     // true
```

Map values that collide:

```php
Set::of(1, 2, 3, 4)->map(fn(int $n) => $n % 2); // Set { 1, 0 }
```

Split words into their distinct letters:

```php
Set::of('hello', 'world')->flatMap(fn(string $word) => str_split($word));
// Set { 'h', 'e', 'l', 'o', 'w', 'r', 'd' }
```

Sort through a Sequence:

```php
$sorted = $tags->toSequence()->sort(); // Sequence ['php', 'rust']
```
