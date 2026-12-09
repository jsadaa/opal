# Time

`SystemTime` is an immutable instant at or after the Unix epoch (1970-01-01 00:00:00 UTC), stored as seconds and nanoseconds. Time spans are PHP's native `Time\Duration`. `SystemTime` cannot go before the epoch, so its arithmetic returns a `Result`. It follows changes to the system clock (NTP, manual): to measure elapsed time, use [`Instant`](#instant).

## SystemTime

| Method                                                     | Returns                                                | Notes                                                                                                   |
| ---------------------------------------------------------- | ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- |
| `SystemTime::now()`                                        | `SystemTime`                                           | Read with `gettimeofday()`: whole microseconds, so the last three digits of `nanos()` are 0.            |
| `SystemTime::fromTimestamp(int $seconds)`                  | `SystemTime`                                           |                                                                                                         |
| `SystemTime::unixEpoch()`                                  | `SystemTime`                                           | Timestamp 0.                                                                                            |
| `SystemTime::max()`                                        | `SystemTime`                                           | The latest representable time.                                                                          |
| `SystemTime::fromDateTimeImmutable(\DateTimeImmutable $d)` | `Result<SystemTime, TimeBeforeUnixEpoch>`              | Keeps the microseconds.                                                                                 |
| `seconds()`                                                | `int`                                                  | Since the epoch.                                                                                        |
| `nanos()`                                                  | `int`                                                  | Within the second, below 1 000 000 000.                                                                 |
| `add(Duration $d)`                                         | `Result<SystemTime, TimeOverflow\|TimeUnderflow>`      | A negative duration moves back.                                                                         |
| `sub(Duration $d)`                                         | `Result<SystemTime, TimeOverflow\|TimeUnderflow>`      | `Err(TimeUnderflow)` before the epoch.                                                                  |
| `durationSince(SystemTime $earlier)`                       | `Result<Duration, TimeReversal\|TimeOverflow>`         | `TimeReversal` if `$earlier` is later; `TimeOverflow` beyond the range of `Duration`, about 292 years.  |
| `elapsed()`                                                | `Result<Duration, TimeReversal\|TimeOverflow>`         | `SystemTime::now()->durationSince($this)`. Follows changes to the system clock: measure with `Instant`. |
| `eq()`, `lt()`, `le()`, `gt()`, `ge()`                     | `bool`                                                 |                                                                                                         |
| `toDateTimeImmutable()`                                    | `Result<\DateTimeImmutable, DateTimeConversionFailed>` |                                                                                                         |

## Instant

A reading of the monotonic clock (`hrtime()`). It never goes back and ignores changes to the system clock, so it is the clock for elapsed time and timeouts. It means nothing outside the current process: display or store a `SystemTime` instead.

| Method                                 | Returns    | Notes                                   |
| -------------------------------------- | ---------- | --------------------------------------- |
| `Instant::now()`                       | `Instant`  |                                         |
| `durationSince(Instant $earlier)`      | `Duration` | Zero if `$earlier` is later.            |
| `elapsed()`                            | `Duration` | `Instant::now()->durationSince($this)`. |
| `eq()`, `lt()`, `le()`, `gt()`, `ge()` | `bool`     |                                         |

## Duration

Opal does not wrap PHP's [`Time\Duration`](https://www.php.net/manual/en/class.time-duration.php) (PHP 8.6): `SystemTime`, `Process::wait()`, `Process::output()` and `Command::withTimeout()` take it as is. It throws instead of returning a `Result`: `Time\TimeException` beyond about 292 years, `ValueError` on invalid input. It can be negative.

```php
use Time\Duration;

$timeout = Duration::fromSeconds(30)->add(Duration::fromMilliseconds(1500));
$timeout->seconds;     // 31
$timeout->nanoseconds; // 500_000_000
Duration::fromSeconds(30) < $timeout; // true
```

## Examples

```php
use Opal\Time\Instant;
use Opal\Time\SystemTime;
use Time\Duration;

$start = Instant::now();
// ... work ...
$took = $start->elapsed(); // Duration

$expiry = SystemTime::now()->add(Duration::fromHours(24)); // Ok(SystemTime)

SystemTime::fromTimestamp(1_700_000_000)
    ->toDateTimeImmutable()
    ->map(fn(\DateTimeImmutable $d) => $d->format('Y-m-d H:i:s')); // Ok('2023-11-14 22:13:20')

SystemTime::unixEpoch()->sub(Duration::fromSeconds(1)); // Err(TimeUnderflow)
SystemTime::fromTimestamp(1_000)->durationSince(SystemTime::fromTimestamp(2_000)); // Err(TimeReversal)
```

Skip files that did not change for a day:

```php
use Opal\Filesystem\Metadata;

$cutoff = SystemTime::now()
    ->sub(Duration::fromHours(24))
    ->unwrap();
$recent = Metadata::read($path)->isOkAnd(fn(Metadata $m) => $m->modified()->gt($cutoff));
```
