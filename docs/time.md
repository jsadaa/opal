# Time

The Time module provides two immutable types for working with time: `SystemTime` and `Duration`. SystemTime represents a specific moment in time (seconds since the Unix epoch with nanosecond precision), while Duration represents a span of time. Both types offer safe arithmetic with overflow checks, returning Result types when operations can fail. Type safety is enforced via static analysis only (no runtime type checking).

The Time module is particularly useful when you need to:
- Capture timestamps and measure elapsed time
- Perform safe time arithmetic without risking silent overflow
- Convert between time units with high precision
- Interoperate with PHP's DateTimeImmutable

## Table of Contents

- [SystemTime](#systemtime)
  - [Creation](#creation)
  - [Accessors](#accessors)
  - [Arithmetic](#arithmetic)
  - [Comparisons](#comparisons)
  - [Conversion](#conversion)
- [Duration](#duration)
  - [Creation](#duration-creation)
  - [Conversions](#conversions)
  - [Sub-Second Components](#sub-second-components)
  - [Arithmetic](#duration-arithmetic)
  - [Comparisons](#duration-comparisons)
  - [Constants and Predicates](#constants-and-predicates)

## SystemTime

SystemTime represents a specific point in time as seconds and nanoseconds since the Unix epoch (1970-01-01 00:00:00 UTC). It provides methods for time arithmetic, comparisons, and conversions to and from PHP's DateTimeImmutable.

### Creation

#### Now

Creates a SystemTime representing the current system time with microsecond precision (PHP's native limit).

```php
$now = SystemTime::now();
```

#### From Timestamp

Creates a SystemTime from a Unix timestamp (seconds since epoch).

```php
$time = SystemTime::ofTimestamp(1_700_000_000);
```

#### Unix Epoch

Creates a SystemTime representing the Unix epoch (timestamp 0).

```php
$epoch = SystemTime::unixEpoch();
$epoch->seconds(); // 0
$epoch->nanos();   // 0
```

#### From DateTimeImmutable

Creates a SystemTime from a PHP DateTimeImmutable. Returns a Result because the datetime must be at or after the Unix epoch.

```php
$datetime = new \DateTimeImmutable('2024-01-15 10:30:00');
$time = SystemTime::ofDateTimeImmutable($datetime);
// Result::ok(SystemTime)

$past = new \DateTimeImmutable('1960-01-01');
$time = SystemTime::ofDateTimeImmutable($past);
// Result::err(TimeBeforeUnixEpoch)
```

### Accessors

#### Seconds

Returns the seconds component (seconds since the Unix epoch).

```php
$time = SystemTime::ofTimestamp(1_700_000_000);
$secs = $time->seconds(); // 1700000000
```

#### Nanos

Returns the nanoseconds component (the fractional part of the second, always less than 1 billion).

```php
$time = SystemTime::now();
$nanos = $time->nanos(); // e.g. 456_000_000
```

### Arithmetic

#### Add

Adds a Duration to a SystemTime. Returns a Result to handle potential overflow.

```php
$time = SystemTime::ofTimestamp(1_000);
$later = $time->add(Duration::ofSeconds(500));
// Result::ok(SystemTime) with seconds() == 1500
```

#### Sub

Subtracts a Duration from a SystemTime. Returns a Result because the result must not be before the Unix epoch.

```php
$time = SystemTime::ofTimestamp(1_000);
$earlier = $time->sub(Duration::ofSeconds(500));
// Result::ok(SystemTime) with seconds() == 500

$epoch = SystemTime::unixEpoch();
$underflow = $epoch->sub(Duration::ofSeconds(1));
// Result::err(TimeUnderflow)
```

#### Elapsed

Returns the Duration between this SystemTime and the current time. This is a convenience for `SystemTime::now()->durationSince($this)`.

```php
$start = SystemTime::now();
// ... perform work ...
$elapsed = $start->elapsed();
// Result::ok(Duration)
```

#### Duration Since

Calculates the Duration between this time and an earlier time. Returns an error if the argument is later than self.

```php
$earlier = SystemTime::ofTimestamp(1_000);
$later = SystemTime::ofTimestamp(1_500);
$duration = $later->durationSince($earlier);
// Result::ok(Duration) with toSeconds() == 500

$reversed = $earlier->durationSince($later);
// Result::err(TimeReversal)
```

### Comparisons

SystemTime supports the full set of comparison methods.

```php
$a = SystemTime::ofTimestamp(1_000);
$b = SystemTime::ofTimestamp(2_000);

$a->eq($b); // false
$a->lt($b); // true
$a->le($b); // true
$a->gt($b); // false
$a->ge($b); // false
```

### Conversion

#### To DateTimeImmutable

Converts a SystemTime to a PHP DateTimeImmutable. Returns a Result because the conversion can fail in edge cases.

```php
$time = SystemTime::ofTimestamp(1_700_000_000);
$datetime = $time->toDateTimeImmutable();
// Result::ok(DateTimeImmutable)

$dt = $datetime->unwrap()->format('Y-m-d H:i:s');
// '2023-11-14 22:13:20'
```

## Duration

Duration represents a span of time stored as whole seconds and nanoseconds. It provides safe arithmetic operations with overflow checks and convenience methods for converting between time units.

### Duration Creation

#### New

Creates a Duration from explicit seconds and nanoseconds components.

```php
$duration = Duration::new(5, 500_000_000); // 5.5 seconds
```

#### From Seconds

```php
$duration = Duration::ofSeconds(60); // 1 minute
```

#### From Milliseconds

```php
$duration = Duration::ofMillis(1_500); // 1.5 seconds
```

#### From Microseconds

```php
$duration = Duration::ofMicros(2_500_000); // 2.5 seconds
```

#### From Nanoseconds

```php
$duration = Duration::ofNanos(1_000_000_000); // 1 second
```

#### From Hours

```php
$duration = Duration::ofHours(2); // 7200 seconds
```

#### From Minutes

```php
$duration = Duration::ofMinutes(30); // 1800 seconds
```


#### From Days

```php
$duration = Duration::ofDays(7); // 604800 seconds
```

#### From Weeks

```php
$duration = Duration::ofWeeks(2); // 1209600 seconds
```

### Conversions

These methods return the total duration expressed in the target unit.

#### To Seconds

```php
$duration = Duration::ofMinutes(2);
$duration->toSeconds(); // 120
```

#### To Milliseconds

```php
$duration = Duration::ofSeconds(3);
$duration->toMillis(); // 3000
```

#### To Microseconds

```php
$duration = Duration::ofSeconds(1);
$duration->toMicros(); // 1_000_000
```

#### To Nanoseconds

```php
$duration = Duration::ofSeconds(1);
$duration->toNanos(); // 1_000_000_000
```

### Sub-Second Components

These methods return only the fractional part of the duration (the portion smaller than one second). They do not return the total duration in that unit.

#### Subsec Nanos

Returns the nanoseconds portion of the fractional second (always less than 1 billion).

```php
$duration = Duration::new(5, 123_456_789);
$duration->subsecNanos(); // 123_456_789
```

#### Subsec Micros

Returns the microseconds portion of the fractional second (always less than 1 million).

```php
$duration = Duration::new(5, 123_456_789);
$duration->subsecMicros(); // 123_456
```

#### Subsec Millis

Returns the milliseconds portion of the fractional second (always less than 1 thousand).

```php
$duration = Duration::new(5, 123_456_789);
$duration->subsecMillis(); // 123
```

### Duration Arithmetic

#### Add (Checked)

Adds two Durations. Returns a Result to handle overflow.

```php
$a = Duration::ofSeconds(10);
$b = Duration::ofSeconds(20);
$sum = $a->add($b); // Result::ok(Duration) with toSeconds() == 30
```

#### Saturating Add

Adds two Durations, clamping to `Duration::maximum()` on overflow instead of returning an error.

```php
$a = Duration::maximum();
$b = Duration::ofSeconds(1);
$sum = $a->saturatingAdd($b); // Duration::maximum()
```

#### Sub (Checked)

Subtracts a Duration from another. Returns an error if the result would be negative.

```php
$a = Duration::ofSeconds(30);
$b = Duration::ofSeconds(10);
$diff = $a->sub($b); // Result::ok(Duration) with toSeconds() == 20

$reversed = $b->sub($a);
// Result::err(DurationOverflow)
```

#### Saturating Sub

Subtracts a Duration, clamping to `Duration::zero()` if the result would be negative.

```php
$a = Duration::ofSeconds(5);
$b = Duration::ofSeconds(10);
$diff = $a->saturatingSub($b); // Duration::zero()
```

#### Mul (Checked)

Multiplies a Duration by an integer scalar. Returns a Result to handle overflow.

```php
$d = Duration::ofSeconds(10);
$product = $d->mul(3); // Result::ok(Duration) with toSeconds() == 30
```

#### Saturating Mul

Multiplies a Duration by an integer, clamping to `Duration::maximum()` on overflow.

```php
$d = Duration::maximum();
$product = $d->saturatingMul(2); // Duration::maximum()
```

#### Div (Checked)

Divides a Duration by a positive integer. Returns an error if the divisor is zero.

```php
$d = Duration::ofSeconds(60);
$half = $d->div(2); // Result::ok(Duration) with toSeconds() == 30

$invalid = $d->div(0);
// Result::err(ZeroDuration)
```

#### Div Duration

Divides a Duration by another Duration, returning a floating-point scalar (as a `Double`).

```php
$a = Duration::ofSeconds(10);
$b = Duration::ofSeconds(3);
$ratio = $a->divDuration($b); // Result::ok(Double::of(3.333...))
```

#### Abs Diff

Computes the absolute difference between two Durations.

```php
$a = Duration::ofSeconds(10);
$b = Duration::ofSeconds(3);
$diff = $a->absDiff($b); // Duration with toSeconds() == 7
```

### Duration Comparisons

Duration supports the full set of comparison and ordering methods.

```php
$a = Duration::ofSeconds(10);
$b = Duration::ofSeconds(20);

$a->eq($b); // false
$a->ne($b); // true
$a->lt($b); // true
$a->le($b); // true
$a->gt($b); // false
$a->ge($b); // false
$a->cmp($b); // -1
```

#### Max and Min

```php
$a = Duration::ofSeconds(10);
$b = Duration::ofSeconds(20);
$a->max($b); // Duration with toSeconds() == 20
$a->min($b); // Duration with toSeconds() == 10
```

#### Clamp

Clamps a Duration between a minimum and a maximum.

```php
$value = Duration::ofSeconds(50);
$clamped = $value->clamp(Duration::ofSeconds(10), Duration::ofSeconds(30));
// Duration with toSeconds() == 30
```

### Constants and Predicates

#### Zero

Creates a Duration of zero time.

```php
$zero = Duration::zero();
$zero->isZero(); // true
```

#### Maximum

Returns the maximum possible Duration value.

```php
$max = Duration::maximum();
```

#### Unit Constants

Convenience methods returning common unit durations.

```php
$ns = Duration::nanosecond();   // 1 nanosecond
$us = Duration::microsecond();  // 1 microsecond
$ms = Duration::millisecond();  // 1 millisecond
$s  = Duration::second();       // 1 second
```

#### Is Zero

Checks whether the Duration spans no time.

```php
$d = Duration::zero();
$d->isZero(); // true

$d = Duration::ofSeconds(1);
$d->isZero(); // false
```

Remember that both SystemTime and Duration are immutable: every operation returns a new instance rather than modifying the original. Operations that can overflow or fail always return a Result, ensuring that error cases are explicitly handled by the caller.
