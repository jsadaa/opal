# Integer

Immutable wrapper for overflow-safe integer arithmetic. `Integer` is an **opt-in toolbox** — module APIs return native `int` for simple values (sizes, counts, timestamps). Use `Integer` when you need checked/saturating arithmetic or want to chain math operations through `Result`. See [Design: Type Strategy](./design.md#type-strategy--native-types-vs-wrapper-types) for the rationale.

## Table of Contents

- [Creation](#creation)
- [Basic Operations](#basic-operations)
- [Inspection](#inspection)
- [Arithmetic Operations](#arithmetic-operations)
- [Overflow-Safe Arithmetic](#overflow-safe-arithmetic)
- [Saturating Arithmetic](#saturating-arithmetic)
- [Comparison](#comparison)
- [Mathematical Functions](#mathematical-functions)
- [Bit Operations](#bit-operations)
- [Conversion](#conversion)
- [Type Safety](#type-safety)

## Creation

### From Native Integer

Creates a new Integer instance from a native PHP integer.

```php
// Create from an integer value
$int = Integer::of(42);
```

## Basic Operations

### To Int

Returns the wrapped native PHP integer value.

```php
$int = Integer::of(42);
$native = $int->toInt(); // 42
```

### To Float

Converts the integer to a floating-point number.

```php
$int = Integer::of(42);
$float = $int->toFloat(); // 42.0
```

## Inspection

### Is Positive

Checks if the integer is positive (greater than 0).

```php
$int = Integer::of(42);
$isPositive = $int->isPositive(); // true

$zero = Integer::of(0);
$isPositive = $zero->isPositive(); // false
```

### Is Negative

Checks if the integer is negative (less than 0).

```php
$int = Integer::of(-42);
$isNegative = $int->isNegative(); // true

$zero = Integer::of(0);
$isNegative = $zero->isNegative(); // false
```

### Is Even

Checks if the integer is even.

```php
$int = Integer::of(42);
$isEven = $int->isEven(); // true

$odd = Integer::of(43);
$isEven = $odd->isEven(); // false
```

### Is Odd

Checks if the integer is odd.

```php
$int = Integer::of(43);
$isOdd = $int->isOdd(); // true

$even = Integer::of(42);
$isOdd = $even->isOdd(); // false
```

### Is Multiple Of

Checks if the integer is a multiple of another value.

```php
$int = Integer::of(10);
$isMultiple = $int->isMultipleOf(2); // true
$isMultiple = $int->isMultipleOf(3); // false
```

### Signum

Returns the sign of the integer as -1, 0, or 1.

```php
$negative = Integer::of(-42);
$sign = $negative->signum(); // Integer::of(-1)

$zero = Integer::of(0);
$sign = $zero->signum(); // Integer::of(0)

$positive = Integer::of(42);
$sign = $positive->signum(); // Integer::of(1)
```

## Arithmetic Operations

> [!WARNING]
> `add()`, `sub()`, and `mul()` use **wrapping arithmetic**: on overflow, the result silently wraps around in two's complement : `Integer::maximum()->add(1)` gives `Integer::minimum()`. For safe alternatives, use `overflowingAdd()` / `overflowingSub()` / `overflowingMul()` (return `Result`) or `saturatingAdd()` / `saturatingSub()` / `saturatingMul()` (clamp to bounds).

### Add

Adds another integer and returns the result. Uses wrapping arithmetic on overflow.

```php
$int = Integer::of(5);
$sum = $int->add(3); // Integer::of(8)
$sum = $int->add(Integer::of(7)); // Integer::of(12)
```

### Subtract

Subtracts another integer and returns the result. Uses wrapping arithmetic on overflow.

```php
$int = Integer::of(10);
$diff = $int->sub(3); // Integer::of(7)
$diff = $int->sub(Integer::of(5)); // Integer::of(5)
```

### Multiply

Multiplies by another integer and returns the result. Uses wrapping arithmetic on overflow.

```php
$int = Integer::of(4);
$product = $int->mul(3); // Integer::of(12)
$product = $int->mul(Integer::of(5)); // Integer::of(20)
```

### Divide

Divides by another integer and returns the result. Returns an error if the divisor is zero.

```php
$int = Integer::of(10);
$resultDiv = $int->div(2); // Result::ok(Integer::of(5))
$resultDiv = $int->div(Integer::of(3)); // Result::ok(Integer::of(3)) - integer division
$resultErr = $int->div(0); // Result::err(new \InvalidArgumentException('Division by zero'))

// Chaining divisions with flatMap
$result = Integer::of(100)
    ->div(2)
    ->flatMap(fn(Integer $n) => $n->div(5)); // Result::ok(Integer::of(10))

// Map the result
$doubled = Integer::of(100)
    ->div(3)
    ->map(fn(Integer $n) => $n->mul(2)); // Result::ok(Integer::of(66))
```

### Division with Floor

Divides by another integer and returns the floor of the result. Rounds towards negative infinity.

```php
$int = Integer::of(10);
$resultDiv = $int->divFloor(3); // Result::ok(Integer::of(3))
$negative = Integer::of(-10);
$resultDiv = $negative->divFloor(3); // Result::ok(Integer::of(-4))
```

### Division with Ceiling

Divides by another integer and returns the ceiling of the result. Rounds towards positive infinity.

```php
$int = Integer::of(10);
$resultDiv = $int->divCeil(3); // Result::ok(Integer::of(4))
$negative = Integer::of(-10);
$resultDiv = $negative->divCeil(3); // Result::ok(Integer::of(-3))
```

### Absolute Value

Returns the absolute value of this integer. Returns `Result` because `abs(PHP_INT_MIN)` is not representable as a PHP integer.

```php
$int = Integer::of(-5);
$abs = $int->abs(); // Result::ok(Integer::of(5))

$int = Integer::of(PHP_INT_MIN);
$abs = $int->abs(); // Result::err(IntegerOverflow)
```

### Absolute Difference

Returns the absolute difference between this integer and another value. Returns `Err(IntegerOverflow)` when the result is not representable as a PHP int (e.g. `abs(PHP_INT_MIN)`, or differences exceeding `PHP_INT_MAX`).

```php
$int = Integer::of(10);
$diff = $int->absDiff(7)->unwrap();              // Integer::of(3)
$diff = $int->absDiff(Integer::of(15))->unwrap(); // Integer::of(5)

Integer::of(\PHP_INT_MAX)->absDiff(\PHP_INT_MIN); // Result::err(IntegerOverflow)
```

### Power

Raises this integer to the power of the given exponent. Returns `Err(NegativeExponent)` for a negative exponent and `Err(IntegerOverflow)` when the result does not fit in an int.

```php
$int = Integer::of(2);
$squared = $int->pow(2); // Result::ok(Integer::of(4))
$cubed = $int->pow(Integer::of(3)); // Result::ok(Integer::of(8))
$overflow = Integer::of(10)->pow(30); // Result::err(IntegerOverflow)
```

### Min

Returns the minimum of this integer and another value.

```php
$int = Integer::of(10);
$min = $int->min(5); // Integer::of(5)
$min = $int->min(Integer::of(15)); // Integer::of(10)
```

### Max

Returns the maximum of this integer and another value.

```php
$int = Integer::of(10);
$max = $int->max(5); // Integer::of(10)
$max = $int->max(Integer::of(15)); // Integer::of(15)
```

### Clamp

Restricts the integer to a specified range.

```php
$int = Integer::of(10);
$clamped = $int->clamp(5, 15); // Integer::of(10) - within range
$clamped = $int->clamp(15, 20); // Integer::of(15) - below range
$clamped = $int->clamp(1, 5); // Integer::of(5) - above range
```

## Overflow-Safe Arithmetic

### Overflowing Add

Adds another integer, checking for overflow. Returns an error on overflow.

```php
$int = Integer::of(10);
$sum = $int->overflowingAdd(5); // Result::ok(Integer::of(15))

$max = Integer::of(PHP_INT_MAX);
$overflow = $max->overflowingAdd(1); // Result::err(new \OverflowException('Integer overflow'))
```

### Overflowing Subtract

Subtracts another integer, checking for overflow. Returns an error on overflow.

```php
$int = Integer::of(10);
$diff = $int->overflowingSub(5); // Result::ok(Integer::of(5))

$min = Integer::of(PHP_INT_MIN);
$overflow = $min->overflowingSub(1); // Result::err(new \OverflowException('Integer overflow'))
```

### Overflowing Multiply

Multiplies by another integer, checking for overflow. Returns an error on overflow.

```php
$int = Integer::of(10);
$product = $int->overflowingMul(5); // Result::ok(Integer::of(50))

$large = Integer::of(PHP_INT_MAX / 2 + 1);
$overflow = $large->overflowingMul(2); // Result::err(new \OverflowException('Integer overflow'))
```

### Overflowing Divide

Divides by another integer, checking for overflow and division by zero. Returns an error on either condition.

```php
$int = Integer::of(10);
$quotient = $int->overflowingDiv(2); // Result::ok(Integer::of(5))
$divByZero = $int->overflowingDiv(0); // Result::err(new \InvalidArgumentException('Division by zero'))
```

## Saturating Arithmetic

Saturating arithmetic operations clamp the result to the maximum or minimum integer value instead of overflowing.

### Saturating Add

Adds another integer, saturating at the bounds of the integer range.

```php
$int = Integer::of(10);
$sum = $int->saturatingAdd(5); // Integer::of(15)

$max = Integer::of(PHP_INT_MAX);
$saturated = $max->saturatingAdd(1); // Integer::of(PHP_INT_MAX) - saturates instead of overflowing
```

### Saturating Subtract

Subtracts another integer, saturating at the bounds of the integer range.

```php
$int = Integer::of(10);
$diff = $int->saturatingSub(5); // Integer::of(5)

$min = Integer::of(PHP_INT_MIN);
$saturated = $min->saturatingSub(1); // Integer::of(PHP_INT_MIN) - saturates instead of overflowing
```

### Saturating Multiply

Multiplies by another integer, saturating at the bounds of the integer range.

```php
$int = Integer::of(10);
$product = $int->saturatingMul(5); // Integer::of(50)

$large = Integer::of(PHP_INT_MAX / 2 + 1);
$saturated = $large->saturatingMul(3); // Integer::of(PHP_INT_MAX) - saturates instead of overflowing
```

### Saturating Divide

Divides by another integer, saturating at the bounds of the integer range and handling division by zero.

```php
$int = Integer::of(10);
$quotient = $int->saturatingDiv(2); // Integer::of(5)
$divByZero = $int->saturatingDiv(0); // Integer::of(0) - returns 0 for division by zero
```

## Comparison

### Equals

Checks if this integer equals another value.

```php
$int = Integer::of(42);
$isEqual = $int->eq(42); // true
$isEqual = $int->eq(Integer::of(42)); // true
$isEqual = $int->eq(43); // false
```

### Greater Than

Checks if this integer is greater than another value.

```php
$int = Integer::of(42);
$isGreaterThan = $int->gt(40); // true
$isGreaterThan = $int->gt(Integer::of(43)); // false
```

### Greater Than or Equal

Checks if this integer is greater than or equal to another value.

```php
$int = Integer::of(42);
$isGreaterThanOrEqual = $int->ge(42); // true
$isGreaterThanOrEqual = $int->ge(Integer::of(43)); // false
```

### Less Than

Checks if this integer is less than another value.

```php
$int = Integer::of(42);
$isLessThan = $int->lt(43); // true
$isLessThan = $int->lt(Integer::of(40)); // false
```

### Less Than or Equal

Checks if this integer is less than or equal to another value.

```php
$int = Integer::of(42);
$isLessThanOrEqual = $int->le(42); // true
$isLessThanOrEqual = $int->le(Integer::of(40)); // false
```

### Compare

Compares this integer with another value and returns -1, 0, or 1.

```php
$int = Integer::of(42);
$cmp = $int->cmp(40); // 1 (greater)
$cmp = $int->cmp(Integer::of(42)); // 0 (equal)
$cmp = $int->cmp(50); // -1 (less)
```

## Mathematical Functions

### Logarithm

`log()`, `log2()` and `log10()` return the floor of the logarithm as `Result<Integer, InvalidLogarithmInput>`. The result is exact for integer bases; `log()` with a fractional base, including the default base e, goes through floats. A value or base <= 0, or a base of 1, gives `Err(InvalidLogarithmInput)`.

```php
Integer::of(10)->log();      // Result::ok(Integer::of(2)), floor of ln(10)
Integer::of(243)->log(3);    // Result::ok(Integer::of(5))
Integer::of(8)->log2();      // Result::ok(Integer::of(3))
Integer::of(100)->log10();   // Result::ok(Integer::of(2))
Integer::of(0)->log10();     // Result::err(InvalidLogarithmInput)
```

### Square Root

Returns the exact floor of the square root as `Result<Integer, NegativeSqrtInput>`.

```php
Integer::of(16)->sqrt(); // Result::ok(Integer::of(4))
Integer::of(10)->sqrt(); // Result::ok(Integer::of(3))
Integer::of(-1)->sqrt(); // Result::err(NegativeSqrtInput)
```

## Bit Operations

### Bitwise AND

Performs a bitwise AND operation.

```php
$int = Integer::of(10); // 1010 in binary
$result = $int->and(6); // 1010 & 0110 = 0010 = Integer::of(2)
```

### Bitwise OR

Performs a bitwise OR operation.

```php
$int = Integer::of(10); // 1010 in binary
$result = $int->or(6); // 1010 | 0110 = 1110 = Integer::of(14)
```

### Bitwise XOR

Performs a bitwise XOR operation.

```php
$int = Integer::of(10); // 1010 in binary
$result = $int->xor(6); // 1010 ^ 0110 = 1100 = Integer::of(12)
```

### Bitwise NOT

Performs a bitwise NOT operation.

```php
$int = Integer::of(10);
$result = $int->not(); // ~10 = -11
```

### Left Shift

Performs a left shift operation.

```php
$int = Integer::of(5); // 101 in binary
$result = $int->leftShift(1); // 101 << 1 = 1010 = Integer::of(10)
```

### Right Shift

Performs a right shift operation.

```php
$int = Integer::of(10); // 1010 in binary
$result = $int->rightShift(1); // 1010 >> 1 = 101 = Integer::of(5)
```

## Type Safety

The Integer class provides type safety through immutable operations. All methods that perform calculations return new Integer instances rather than modifying the original, ensuring consistent behavior.

```php
$a = Integer::of(10);
$b = $a->add(5); // $b is 15, $a remains 10

// Method chaining for complex calculations
$result = Integer::of(10)
    ->mul(2)        // 20
    ->add(5)        // 25
    ->sub(3);       // 22
```
