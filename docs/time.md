# Time

`SystemTime` is an instant since the Unix epoch with nanosecond precision. Time spans use PHP's native `Time\Duration`. `SystemTime` arithmetic returns `Result` to handle overflow and times before the epoch.

## Table of Contents

- [SystemTime](#systemtime)
  - [Creation](#creation)
  - [Accessors](#accessors)
  - [Arithmetic](#arithmetic)
  - [Comparisons](#comparisons)
  - [Conversion](#conversion)
- [Duration](#duration)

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

Adds a Duration to a SystemTime. Returns a Result to handle overflow, or a time before the epoch when the duration is negative.

```php
$time = SystemTime::ofTimestamp(1_000);
$later = $time->add(Duration::fromSeconds(500));
// Result::ok(SystemTime) with seconds() == 1500
```

#### Sub

Subtracts a Duration from a SystemTime. Returns a Result because the result must not be before the Unix epoch.

```php
$time = SystemTime::ofTimestamp(1_000);
$earlier = $time->sub(Duration::fromSeconds(500));
// Result::ok(SystemTime) with seconds() == 500

$epoch = SystemTime::unixEpoch();
$underflow = $epoch->sub(Duration::fromSeconds(1));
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

Calculates the Duration between this time and an earlier time. Returns `TimeReversal` if the argument is later than self, `TimeOverflow` if the gap exceeds the range of `Time\Duration`.

```php
$earlier = SystemTime::ofTimestamp(1_000);
$later = SystemTime::ofTimestamp(1_500);
$duration = $later->durationSince($earlier);
// Result::ok(Duration) with ->seconds === 500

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

Durations use PHP's native [`Time\Duration`](https://www.php.net/manual/en/class.time-duration.php) (PHP 8.6). Opal does not wrap it: `SystemTime::add()`, `sub()`, `durationSince()`, `elapsed()` and the Process timeouts take or return a `Time\Duration` directly.

```php
use Time\Duration;

$timeout = Duration::fromSeconds(30);
$delay = Duration::fromMilliseconds(1500);
$total = $timeout->add($delay); // 31.5 s

$timeout < $total; // true
$total->seconds;     // 31
$total->nanoseconds; // 500_000_000
```

`Time\Duration` throws instead of returning a `Result`: `Time\TimeException` beyond about 292 years, `ValueError` on invalid input. Durations can be negative: adding a negative duration to a `SystemTime` moves it backwards.
