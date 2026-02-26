# Pair

Pair is an immutable, generic container that holds exactly two values of potentially different types. It is the simplest composite type in Opal's collection module, useful for associating two related values without defining a dedicated class. Type safety is enforced via static analysis only (no runtime type checking).

Pairs are particularly useful when you need to:
- Return two values from a function
- Associate a key with a value
- Work with zipped Sequences or Map entries

## Table of Contents

- [Creation](#creation)
- [Accessing Elements](#accessing-elements)
- [Usage with Sequence and Map](#usage-with-sequence-and-map)

## Creation

### From Two Values

Creates a new Pair from two values. The types of the first and second elements are inferred by the static analyser.

```php
$pair = Pair::of('name', 42);

$pair = Pair::of(Str::of('key'), Sequence::of(1, 2, 3));
```

## Accessing Elements

### First

Returns the first element of the Pair.

```php
$pair = Pair::of('Alice', 95);
$name = $pair->first(); // 'Alice'
```

### Second

Returns the second element of the Pair.

```php
$pair = Pair::of('Alice', 95);
$score = $pair->second(); // 95
```

## Usage with Sequence and Map

Pair is the element type produced by `Sequence::zip()`. Each zipped entry is a `Pair<A, B>` whose elements are accessible via `first()` and `second()`.

```php
$names = Sequence::of('Alice', 'Bob', 'Charlie');
$scores = Sequence::of(95, 78, 92);
$zipped = $names->zip($scores); // Sequence<Pair<string, int>>

$zipped->forEach(function (Pair $entry) {
    echo $entry->first() . ': ' . $entry->second();
});
// Alice: 95
// Bob: 78
// Charlie: 92
```

Pair can also be used to build key-value structures manually before inserting them into a Map or any other associative collection.

```php
$entries = Sequence::of(
    Pair::of('x', 1),
    Pair::of('y', 2),
    Pair::of('z', 3),
);

$entry = $entries->find(fn(Pair $p) => $p->first() === 'y');
// Option::some(Pair::of('y', 2))
```

Remember that Pair is immutable: the values it holds cannot be changed after creation.
