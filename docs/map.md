# Map

`Map<K, V>` is an immutable key-value collection with O(1) lookups. Every method returns a new Map. It implements `Countable` and `IteratorAggregate`: `foreach` yields `[$key, $value]` pairs in insertion order. Replacing the value of a key, with `add()` or `append()`, keeps its place; a key removed then added again goes last.

Keys can be scalars, arrays or objects. Scalar and array keys compare by value, object keys by identity. Floats compare exactly: all `NAN` values make one key and `-0.0` is `0.0`. The Map keeps a reference to each object key, so the object is not garbage-collected while the Map lives. Key and value types are checked by Psalm only, not at runtime.

## Create

| Method                                    | Returns     | Notes                                                   |
| ----------------------------------------- | ----------- | ------------------------------------------------------- |
| `Map::of(K $key, V $value)`               | `Map<K, V>` | One entry.                                              |
| `Map::fromKeys(array<K> $keys, V $value)` | `Map<K, V>` | The same value for every key.                           |
| `Map::fromPairs(Pair<K, V> ...$pairs)`    | `Map<K, V>` | A later pair replaces an earlier one with the same key. |
| `Map::new()`                              | `Map<K, V>` | Empty.                                                  |

## Read

| Method                                   | Returns              | Notes                                                         |
| ---------------------------------------- | -------------------- | ------------------------------------------------------------- |
| `size()`                                 | `int`                | Same as `count($map)`.                                        |
| `isEmpty()`                              | `bool`               |                                                               |
| `get(K $key)`                            | `Option<V>`          | `None` if the key is missing.                                 |
| `containsKey(K $key)`                    | `bool`               |                                                               |
| `containsValue(V $value)`                | `bool`               | Compares with `===`.                                          |
| `find(callable(K, V): bool)`             | `Option<Pair<K, V>>` | First matching entry.                                         |
| `eq(Map<K, V> $other)`                   | `bool`               | Same keys, values compared with `===`. Order does not matter. |
| `fold(callable(U, K, V): U, U $initial)` | `U`                  |                                                               |
| `forEach(callable(K, V): void)`          | `void`               | For side effects.                                             |
| `keys()`                                 | `Set<K>`             |                                                               |
| `values()`                               | `Sequence<V>`        |                                                               |
| `toArray()`                              | `array<array{K, V}>` | List of `[key, value]` pairs.                                 |
| `toIter()`                               | `Iter<Pair<K, V>>`   |                                                               |

## Change and transform

| Method                               | Returns     | Notes                                                                              |
| ------------------------------------ | ----------- | ---------------------------------------------------------------------------------- |
| `add(K $key, V $value)`              | `Map<K, V>` | Replaces the value if the key exists.                                              |
| `remove(K $key)`                     | `Map<K, V>` | Unchanged if the key is missing.                                                   |
| `append(Map<K, V> $other)`           | `Map<K, V>` | `$other` wins on shared keys.                                                      |
| `map(callable(K, V): U)`             | `Map<K, U>` | Keeps the keys.                                                                    |
| `filter(callable(K, V): bool)`       | `Map<K, V>` |                                                                                    |
| `flatMap(callable(K, V): Map<K, U>)` | `Map<K, U>` | Merges the returned Maps; a later entry replaces an earlier one with the same key. |
| `clear()`                            | `Map<K, V>` | Empty.                                                                             |

## Examples

Read with a default, or turn a missing key into an error:

```php
use Opal\Collection\Map;

$scores = Map::of('Alice', 95)->add('Bob', 78);

$scores->get('Bob')->unwrapOr(0);                          // 78
$scores->get('Eve')->toResult(new StudentNotFound('Eve')); // Err(StudentNotFound)
```

Merge defaults with overrides:

```php
$defaults = Map::of('host', 'localhost')->add('port', '5432');
$config = $defaults->append(Map::of('host', 'db.internal'));
// Map { 'host' => 'db.internal', 'port' => '5432' }
```

Filter entries, then transform the values:

```php
$prices = Map::of('apple', 1.50)
    ->add('banana', 0.75)
    ->add('cherry', 3.00);

$discounted = $prices
    ->filter(fn(string $fruit, float $price) => $price > 1.0)
    ->map(fn(string $fruit, float $price) => $price * 0.9);
// Map { 'apple' => 1.35, 'cherry' => 2.7 }
```

Iterate, aggregate, search:

```php
foreach ($scores as [$name, $score]) {
    IO::println('{}: {}', $name, $score);
}

$total = $scores->fold(fn(int $sum, string $name, int $score) => $sum + $score, 0); // 173

$scores
    ->find(fn(string $name, int $score) => $score > 90)
    ->map(fn(Pair $entry) => $entry->first()); // Some('Alice')
```

Objects as keys:

```php
$alice = new User('Alice');
$roles = Map::of($alice, 'admin');

$roles->get($alice);                    // Some('admin')
$roles->containsKey(new User('Alice')); // false: another instance
```
