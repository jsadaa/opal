# Integer

`Integer` wraps a native `int` with checked, saturating and wrapping arithmetic. It is an opt-in toolbox: Opal's modules return native `int`. Wrap an `int` with `Integer::from()`, get it back with `toInt()`; [the design notes](./design.md#native-types-and-wrapper-types) explain this choice. `Integer` is immutable and `Stringable`, and every argument accepts `int` or `Integer`.

Three families handle overflow:

- `add()`, `sub()` and `mul()` wrap in two's complement: `Integer::maximum()->add(1)` is `Integer::minimum()`.
- `checkedAdd()`, `checkedSub()` and `checkedMul()` return `Err(IntegerOverflow)`.
- `saturatingAdd()`, `saturatingSub()` and `saturatingMul()` stop at `PHP_INT_MAX` or `PHP_INT_MIN`.

Every division returns `Err(DivisionByZero)` for a zero divisor. `PHP_INT_MIN / -1` overflows: `div()`, `divFloor()` and `divCeil()` wrap to `PHP_INT_MIN`, `checkedDiv()` returns `Err(IntegerOverflow)`, `saturatingDiv()` gives `PHP_INT_MAX`.

## Create and convert

| Method                                     | Returns   | Notes                         |
| ------------------------------------------ | --------- | ----------------------------- |
| `Integer::from(int $n)`                    | `Integer` |                               |
| `Integer::maximum()`, `Integer::minimum()` | `Integer` | `PHP_INT_MAX`, `PHP_INT_MIN`. |
| `toInt()`                                  | `int`     |                               |
| `toFloat()`                                | `float`   |                               |
| `map(callable(int): int)`                  | `Integer` |                               |

## Arithmetic

| Method                                                        | Returns                                              | Notes                                                                                                                                     |
| ------------------------------------------------------------- | ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `add($n)`, `sub($n)`, `mul($n)`                               | `Integer`                                            | Wrap on overflow.                                                                                                                         |
| `checkedAdd($n)`, `checkedSub($n)`, `checkedMul($n)`          | `Result<Integer, IntegerOverflow>`                   |                                                                                                                                           |
| `saturatingAdd($n)`, `saturatingSub($n)`, `saturatingMul($n)` | `Integer`                                            |                                                                                                                                           |
| `div($n)`                                                     | `Result<Integer, DivisionByZero>`                    | Truncates toward zero.                                                                                                                    |
| `divFloor($n)`, `divCeil($n)`                                 | `Result<Integer, DivisionByZero>`                    | Round toward −∞ and +∞: `-10` by `3` gives `-4` and `-3`.                                                                                 |
| `checkedDiv($n)`                                              | `Result<Integer, IntegerOverflow\|DivisionByZero>`   |                                                                                                                                           |
| `saturatingDiv($n)`                                           | `Result<Integer, DivisionByZero>`                    |                                                                                                                                           |
| `abs()`                                                       | `Result<Integer, IntegerOverflow>`                   | `Err` for `PHP_INT_MIN`.                                                                                                                  |
| `absDiff($n)`                                                 | `Result<Integer, IntegerOverflow>`                   | `Err` when the difference exceeds `PHP_INT_MAX`.                                                                                          |
| `pow($exp)`                                                   | `Result<Integer, NegativeExponent\|IntegerOverflow>` |                                                                                                                                           |
| `sqrt()`                                                      | `Result<Integer, NegativeSqrtInput>`                 | Exact floor.                                                                                                                              |
| `log(float $base = M_E)`                                      | `Result<Integer, InvalidLogarithmInput>`             | Floor. Exact for an integer base; a fractional base, `e` included, goes through floats. `Err` for a value ≤ 0, a base ≤ 0 or a base of 1. |
| `log2()`, `log10()`                                           | `Result<Integer, InvalidLogarithmInput>`             | Exact floor. `Err` for a value ≤ 0.                                                                                                       |

## Compare and inspect

| Method                                           | Returns   | Notes                          |
| ------------------------------------------------ | --------- | ------------------------------ |
| `eq($n)`, `gt($n)`, `ge($n)`, `lt($n)`, `le($n)` | `bool`    |                                |
| `cmp($n)`                                        | `Integer` | `-1`, `0` or `1`.              |
| `min($n)`, `max($n)`                             | `Integer` |                                |
| `clamp($min, $max)`                              | `Integer` | `ValueError` if `$min > $max`. |
| `signum()`                                       | `Integer` | `-1`, `0` or `1`.              |
| `isPositive()`, `isNegative()`                   | `bool`    | `0` is neither.                |
| `isEven()`, `isOdd()`                            | `bool`    |                                |
| `isMultipleOf($n)`                               | `bool`    | `false` for `0`.               |

## Bits

| Method                                  | Returns   |
| --------------------------------------- | --------- |
| `and($n)`, `or($n)`, `xor($n)`, `not()` | `Integer` |
| `leftShift($n)`, `rightShift($n)`       | `Integer` |

## Examples

Chain operations that may overflow or divide by zero:

```php
use Opal\Type\Integer;

$share = Integer::from($totalCents)
    ->checkedMul($quantity)                              // Result<Integer, IntegerOverflow>
    ->flatMap(fn(Integer $n) => $n->checkedDiv($buyers)) // Err(DivisionByZero) without buyers
    ->map(fn(Integer $n) => $n->toInt());
```

The three overflow behaviors:

```php
Integer::maximum()->add(1);           // Integer(PHP_INT_MIN)
Integer::maximum()->checkedAdd(1);    // Err(IntegerOverflow)
Integer::maximum()->saturatingAdd(1); // Integer(PHP_INT_MAX)
```

Count pages:

```php
Integer::from(31)->divCeil(10); // Ok(Integer(4))
```

Parse, then compute:

```php
use Opal\Type\Str;

Str::from('243')
    ->parseInt()
    ->map(Integer::from(...))
    ->flatMap(fn(Integer $n) => $n->log(3)); // Ok(Integer(5))
```

Flags:

```php
$flags = Integer::from(0b1010);
$flags->and(0b0110);  // Integer(2)
$flags->or(0b0110);   // Integer(14)
$flags->leftShift(1); // Integer(20)
```
