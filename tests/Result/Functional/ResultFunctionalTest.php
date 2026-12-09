<?php

declare(strict_types = 1);

namespace Opal\Tests\Result\Functional;

use Opal\Collection\Sequence;
use Opal\Json\Json;
use Opal\Result\Result;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class ResultFunctionalTest extends TestCase
{
    public function testErrorPropagationPipeline(): void
    {
        $pipeline = static function(Str $rawJson): Result {
            return Result::ok($rawJson)
                ->flatMap(
                    static fn(Str $json) => Json::decode($json)
                        ->mapErr(static fn() => 'JSON decode failed'),
                )
                ->flatMap(
                    static fn(array $data) => isset($data['amount'])
                        ? Result::ok($data)
                        : Result::err('Missing required field: amount'),
                )
                ->flatMap(
                    static function(array $data) {
                        $amount = $data['amount'];

                        return \is_numeric($amount) && $amount > 0
                            ? Result::ok(['amount' => (float) $amount, 'currency' => $data['currency'] ?? 'USD'])
                            : Result::err('Invalid amount: ' . $amount);
                    },
                );
        };

        $ok = $pipeline(Str::from('{"amount": 42.50, "currency": "EUR"}'));
        $this->assertTrue($ok->isOk());
        $this->assertSame(42.50, $ok->unwrap()['amount']);
        $this->assertSame('EUR', $ok->unwrap()['currency']);

        $badJson = $pipeline(Str::from('not json'));
        $this->assertTrue($badJson->isErr());
        $this->assertSame('JSON decode failed', $badJson->unwrapErr());

        $missingField = $pipeline(Str::from('{"name": "test"}'));
        $this->assertTrue($missingField->isErr());
        $this->assertStringContainsString('Missing required field', $missingField->unwrapErr());

        $badAmount = $pipeline(Str::from('{"amount": -5}'));
        $this->assertTrue($badAmount->isErr());
        $this->assertStringContainsString('Invalid amount', $badAmount->unwrapErr());
    }

    public function testRecoveryStrategies(): void
    {
        $primary = Result::err('primary failed');
        $fallback = Result::ok('fallback value');
        $this->assertSame('fallback value', $primary->or($fallback)->unwrap());

        $result = Result::err('connection_timeout')
            ->orElse(
                static fn(string $error) => match ($error) {
                    'connection_timeout' => Result::ok('cached_value'),
                    'not_found' => Result::err('no cache available'),
                    default => Result::err($error),
                },
            );
        $this->assertSame('cached_value', $result->unwrap());

        $apiError = Result::err(['code' => 404, 'message' => 'Not found']);
        $humanReadable = $apiError->mapErr(
            static fn(array $err) => "Error {$err['code']}: {$err['message']}",
        );
        $this->assertSame('Error 404: Not found', $humanReadable->unwrapErr());

        $missing = Result::err('not found');
        $this->assertSame(0, $missing->unwrapOr(0));

        $message = Result::err('timeout')->match(
            static fn(string $value) => "Got: $value",
            static fn(string $error) => "Failed: $error",
        );
        $this->assertSame('Failed: timeout', $message);
    }

    public function testValidationPipeline(): void
    {
        $validateName = static fn(string $name): Result => Str::from($name)->size() >= 2
            ? Result::ok($name)
            : Result::err('Name must be at least 2 characters');

        $validateEmail = static fn(string $email): Result => \filter_var($email, \FILTER_VALIDATE_EMAIL) !== false
            ? Result::ok($email)
            : Result::err("Invalid email: $email");

        $validateAge = static fn(int $age): Result => ($age >= 18 && $age <= 120)
            ? Result::ok($age)
            : Result::err("Age must be between 18 and 120, got: $age");

        $validated = Sequence::of(
            ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30],
            ['name' => 'A', 'email' => 'bob@example.com', 'age' => 25],
            ['name' => 'Charlie', 'email' => 'invalid', 'age' => 35],
            ['name' => 'Diana', 'email' => 'diana@example.com', 'age' => 15],
        )
            ->map(
                static fn(array $entry) => $validateName($entry['name'])
                    ->flatMap(static fn(string $name) => $validateEmail($entry['email'])
                        ->flatMap(static fn(string $email) => $validateAge($entry['age'])
                            ->map(static fn(int $age) => ['name' => $name, 'email' => $email, 'age' => $age]))),
            );

        $valid = $validated->filterMap(static fn(Result $r) => $r->toOption());
        $this->assertSame(1, $valid->size());
        $this->assertSame('Alice', $valid->first()->unwrap()['name']);

        $errors = $validated
            ->filter(static fn(Result $r) => $r->isErr())
            ->map(static fn(Result $r) => $r->unwrapErr());
        $this->assertSame(3, $errors->size());
    }

    public function testResultToOptionBridge(): void
    {
        $ok = Result::ok(42);
        $err = Result::err('failed');

        $this->assertSame(42, $ok->toOption()->unwrap());
        $this->assertTrue($err->toOption()->isNone());

        $sources = Sequence::of(
            Result::err('source 1 unavailable'),
            Result::err('source 2 timeout'),
            Result::ok('data from source 3'),
            Result::ok('data from source 4'),
        );

        $firstSuccess = $sources->findMap(static fn(Result $r) => $r->toOption());
        $this->assertSame('data from source 3', $firstSuccess->unwrap());
    }

    public function testInspectForSideEffects(): void
    {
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
        $nested = Result::ok(Result::ok(42));
        $flat = $nested->flatten();
        $this->assertSame(42, $flat->unwrap());

        $nestedErr = Result::ok(Result::err('inner error'));
        $flatErr = $nestedErr->flatten();
        $this->assertTrue($flatErr->isErr());
        $this->assertSame('inner error', $flatErr->unwrapErr());

        $outerErr = Result::err('outer error');
        $this->assertSame('outer error', $outerErr->flatten()->unwrapErr());
    }
}
