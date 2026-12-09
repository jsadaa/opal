# Pair

`Pair<A, B>` holds two values, possibly of different types. `Sequence::zip()`, `Sequence::partition()` and `Map::find()` return Pairs; `Map::fromPairs()` takes them.

| Method                          | Returns      |
| ------------------------------- | ------------ |
| `Pair::of(A $first, B $second)` | `Pair<A, B>` |
| `first()`                       | `A`          |
| `second()`                      | `B`          |

## Examples

```php
use Opal\Collection\Map;
use Opal\Collection\Pair;
use Opal\Collection\Sequence;
use Opal\Io\IO;

Sequence::of('Alice', 'Bob')
    ->zip(Sequence::of(95, 78)) // Sequence<Pair<string, int>>
    ->forEach(fn(Pair $entry) => IO::println('{}: {}', $entry->first(), $entry->second()));
// Alice: 95
// Bob: 78

$coords = Map::fromPairs(Pair::of('x', 1), Pair::of('y', 2));
$coords->find(fn(string $axis, int $value) => $value === 2); // Some(Pair('y', 2))
```
