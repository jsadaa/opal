<?php

declare(strict_types = 1);

namespace Opal\Tests\Result\Functional;

use Opal\Collection\Sequence;
use Opal\Result\Result;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class ResultFunctionalTest extends TestCase
{
    public function testErrorPropagationPipeline(): void
    {
        // Simulate a multi-step processing pipeline where any step can fail
        $pipeline = static function(string $rawJson): Result {
            return Result::ok($rawJson)
                ->flatMap(static function(string $json) {
                    $decoded = \json_decode($json, true);

                    return $decoded !== null
                        ? Result::ok($decoded)
                        : Result::err('JSON decode failed');
                })
                ->flatMap(static function(array $data) {
                    return isset($data['amount'])
                        ? Result::ok($data)
                        : Result::err('Missing required field: amount');
                })
                ->flatMap(static function(array $data) {
                    $amount = $data['amount'];

                    return \is_numeric($amount) && $amount > 0
                        ? Result::ok(['amount' => (float) $amount, 'currency' => $data['currency'] ?? 'USD'])
                        : Result::err('Invalid amount: ' . $amount);
                });
        };

        // Success path
        $ok = $pipeline('{"amount": 42.50, "currency": "EUR"}');
        $this->assertTrue($ok->isOk());
        $this->assertSame(42.50, $ok->unwrap()['amount']);
        $this->assertSame('EUR', $ok->unwrap()['currency']);

        // Failure: invalid JSON — short-circuits at step 1
        $badJson = $pipeline('not json');
        $this->assertTrue($badJson->isErr());
        $this->assertSame('JSON decode failed', $badJson->unwrapErr());

        // Failure: missing field — short-circuits at step 2
        $missingField = $pipeline('{"name": "test"}');
        $this->assertTrue($missingField->isErr());
        $this->assertStringContainsString('Missing required field', $missingField->unwrapErr());

        // Failure: invalid amount — short-circuits at step 3
        $badAmount = $pipeline('{"amount": -5}');
        $this->assertTrue($badAmount->isErr());
        $this->assertStringContainsString('Invalid amount', $badAmount->unwrapErr());
    }

    public function testRecoveryStrategies(): void
    {
        // Demonstrate different ways to recover from errors

        // or(): provide an alternative Result
        $primary = Result::err('primary failed');
        $fallback = Result::ok('fallback value');
        $this->assertSame('fallback value', $primary->or($fallback)->unwrap());

        // orElse(): compute a recovery based on the error
        $result = Result::err('connection_timeout')
            ->orElse(static function(string $error) {
                return match ($error) {
                    'connection_timeout' => Result::ok('cached_value'),
                    'not_found' => Result::err('no cache available'),
                    default => Result::err($error),
                };
            });
        $this->assertSame('cached_value', $result->unwrap());

        // mapErr(): transform error type without touching the success path
        $apiError = Result::err(['code' => 404, 'message' => 'Not found']);
        $humanReadable = $apiError->mapErr(
            static fn(array $err) => "Error {$err['code']}: {$err['message']}",
        );
        $this->assertSame('Error 404: Not found', $humanReadable->unwrapErr());

        // unwrapOr(): extract with default
        $missing = Result::err('not found');
        $this->assertSame(0, $missing->unwrapOr(0));

        // match(): exhaustive handling
        $message = Result::err('timeout')->match(
            static fn(string $value) => "Got: $value",
            static fn(string $error) => "Failed: $error",
        );
        $this->assertSame('Failed: timeout', $message);
    }

    public function testValidationPipeline(): void
    {
        // Validate a user registration form — collect all validations
        $validateName = static fn(string $name): Result => Str::of($name)->size() >= 2
            ? Result::ok($name)
            : Result::err('Name must be at least 2 characters');

        $validateEmail = static fn(string $email): Result => \filter_var($email, \FILTER_VALIDATE_EMAIL) !== false
            ? Result::ok($email)
            : Result::err("Invalid email: $email");

        $validateAge = static fn(int $age): Result => ($age >= 18 && $age <= 120)
            ? Result::ok($age)
            : Result::err("Age must be between 18 and 120, got: $age");

        // Apply all validations, collect results
        $entries = Sequence::of(
            ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30],
            ['name' => 'A', 'email' => 'bob@example.com', 'age' => 25],
            ['name' => 'Charlie', 'email' => 'invalid', 'age' => 35],
            ['name' => 'Diana', 'email' => 'diana@example.com', 'age' => 15],
        );

        $validated = $entries->map(static function(array $entry) use ($validateName, $validateEmail, $validateAge) {
            return $validateName($entry['name'])
                ->flatMap(static fn(string $name) => $validateEmail($entry['email'])
                    ->flatMap(static fn(string $email) => $validateAge($entry['age'])
                        ->map(static fn(int $age) => ['name' => $name, 'email' => $email, 'age' => $age])));
        });

        // Only Alice passes all validations
        $valid = $validated->filterMap(static fn(Result $r) => $r->toOption());
        $this->assertSame(1, $valid->size());
        $this->assertSame('Alice', $valid->first()->unwrap()['name']);

        // Collect error messages
        $errors = $validated
            ->filter(static fn(Result $r) => $r->isErr())
            ->map(static fn(Result $r) => $r->unwrapErr());
        $this->assertSame(3, $errors->size());
    }

    public function testResultToOptionBridge(): void
    {
        // toOption() discards the error, keeping only presence/absence
        $ok = Result::ok(42);
        $err = Result::err('failed');

        $this->assertSame(42, $ok->toOption()->unwrap());
        $this->assertTrue($err->toOption()->isNone());

        // Practical use: try multiple sources, take first success
        $sources = Sequence::of(
            Result::err('source 1 unavailable'),
            Result::err('source 2 timeout'),
            Result::ok('data from source 3'),
            Result::ok('data from source 4'),
        );

        // findMap with toOption to get first successful result
        $firstSuccess = $sources->findMap(static fn(Result $r) => $r->toOption());
        $this->assertSame('data from source 3', $firstSuccess->unwrap());
    }

    public function testInspectForSideEffects(): void
    {
        // inspect and inspectErr allow side effects without breaking the chain
        $log = [];

        $result = Result::ok(42)
            ->inspect(static function(int $value) use (&$log) {
                $log[] = "Processing value: $value";
            })
            ->map(static fn(int $n) => $n * 2)
            ->inspect(static function(int $value) use (&$log) {
                $log[] = "After doubling: $value";
            });

        $this->assertSame(84, $result->unwrap());
        $this->assertSame(['Processing value: 42', 'After doubling: 84'], $log);

        // inspectErr on error path
        $errorLog = [];
        Result::err('network timeout')
            ->inspectErr(static function(string $err) use (&$errorLog) {
                $errorLog[] = "Error occurred: $err";
            })
            ->orElse(static fn() => Result::ok('cached'));

        $this->assertSame(['Error occurred: network timeout'], $errorLog);
    }

    public function testFlattenNestedResults(): void
    {
        // flatten() unwraps one level of Result nesting
        $nested = Result::ok(Result::ok(42));
        $flat = $nested->flatten();
        $this->assertSame(42, $flat->unwrap());

        // Nested error
        $nestedErr = Result::ok(Result::err('inner error'));
        $flatErr = $nestedErr->flatten();
        $this->assertTrue($flatErr->isErr());
        $this->assertSame('inner error', $flatErr->unwrapErr());

        // Outer error — flatten preserves it
        $outerErr = Result::err('outer error');
        $this->assertSame('outer error', $outerErr->flatten()->unwrapErr());
    }
}
