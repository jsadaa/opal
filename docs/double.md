# Double

`Double` wraps a native `float` with arithmetic, comparison, rounding and math functions. Like [`Integer`](./integer.md), it is an opt-in toolbox: Opal's modules return native `float`. `Double` is immutable and `Stringable`, and every argument accepts `float`, `int` or `Double`.

Only `div()` returns a `Result`. The other functions follow IEEE floats: outside their domain (`sqrt()` of a negative, `ln()` of 0, `asin()` of 2, `rem()` by 0), they return NaN, which `isNan()` detects.

`eq()` compares with `===`, so `Double::from(0.1 + 0.2)->eq(0.3)` is `false`. Use `approxEq()` for computed values.

## Create and convert

| Method                                                         | Returns   | Notes                                                                                                                       |
| -------------------------------------------------------------- | --------- | --------------------------------------------------------------------------------------------------------------------------- |
| `Double::from(float\|int\|Double $x)`                          | `Double`  |                                                                                                                             |
| `Double::pi()`, `Double::e()`                                  | `Double`  |                                                                                                                             |
| `Double::infinity()`, `Double::negInfinity()`, `Double::nan()` | `Double`  |                                                                                                                             |
| `toFloat()`                                                    | `float`   |                                                                                                                             |
| `toInt()`                                                      | `int`     | Truncates. Saturates like `as` in Rust: `NAN` gives 0, a value beyond the `int` range gives `PHP_INT_MAX` or `PHP_INT_MIN`. |
| `round()`, `floor()`, `ceil()`, `truncate()`                   | `Integer` | Saturate like `toInt()`.                                                                                                    |
| `fractional()`                                                 | `Double`  | `x - floor(x)`: `-1.25` gives `0.75`.                                                                                       |
| `toRadians()`, `toDegrees()`                                   | `Double`  | From degrees, from radians.                                                                                                 |
| `map(callable(float): float)`                                  | `Double`  |                                                                                                                             |

## Arithmetic

| Method                          | Returns                          | Notes                                              |
| ------------------------------- | -------------------------------- | -------------------------------------------------- |
| `add($x)`, `sub($x)`, `mul($x)` | `Double`                         |                                                    |
| `div($x)`                       | `Result<Double, DivisionByZero>` | `Err` for `0`.                                     |
| `rem($x)`                       | `Double`                         | Same as `fmod()`. NaN for `0`.                     |
| `pow($exp)`                     | `Double`                         |                                                    |
| `abs()`, `absDiff($x)`          | `Double`                         |                                                    |
| `min($x)`, `max($x)`            | `Double`                         |                                                    |
| `clamp($min, $max)`             | `Double`                         | `ValueError` if `$min > $max` or a bound is `NAN`. |

## Compare and inspect

| Method                                  | Returns   | Notes                     |
| --------------------------------------- | --------- | ------------------------- |
| `eq($x)`                                | `bool`    | Compares with `===`.      |
| `approxEq($x, $epsilon = 1e-9)`         | `bool`    | `abs(a - b) <= $epsilon`. |
| `gt($x)`, `ge($x)`, `lt($x)`, `le($x)`  | `bool`    |                           |
| `cmp($x)`, `signum()`                   | `Integer` | `-1`, `0` or `1`.         |
| `isPositive()`, `isNegative()`          | `bool`    | `0` is neither.           |
| `isFinite()`, `isInfinite()`, `isNan()` | `bool`    |                           |
| `isInteger()`                           | `bool`    | No fractional part.       |

## Math

| Method                               | Returns  | Notes                                  |
| ------------------------------------ | -------- | -------------------------------------- |
| `sqrt()`, `cbrt()`                   | `Double` | `cbrt()` accepts negatives.            |
| `exp()`, `ln()`, `log2()`, `log10()` | `Double` |                                        |
| `log(float\|Double $base)`           | `Double` | NaN for a base ≤ 0 or 1.               |
| `sin()`, `cos()`, `tan()`            | `Double` | In radians.                            |
| `asin()`, `acos()`, `atan()`         | `Double` |                                        |
| `atan2($x)`                          | `Double` | Angle of the point (`$x`, this value). |
| `sinh()`, `cosh()`, `tanh()`         | `Double` |                                        |

## Examples

```php
use Opal\Type\Double;

// Distance between two points
$distance = Double::from($dx)
    ->pow(2)
    ->add(Double::from($dy)->pow(2))
    ->sqrt();

// Average, rounded; Err(DivisionByZero) on an empty set
$average = Double::from($sum)
    ->div($count)
    ->map(fn(Double $d) => $d->round());

// Computed floats
Double::from(0.1 + 0.2)->approxEq(0.3); // true

// Angles
Double::from(90)
    ->toRadians()
    ->sin(); // Double(1.0)

// Out of domain
Double::from(-1)
    ->sqrt()
    ->isNan(); // true
```
