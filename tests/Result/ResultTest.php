<?php

declare(strict_types = 1);

namespace Opal\Tests\Result;

use Opal\Option\Option;
use Opal\Result\Exception\UnwrapError;
use Opal\Result\Result;
use PHPUnit\Framework\TestCase;

final class ResultTest extends TestCase
{
    public function testOkCreatesSuccessfulResult(): void
    {
        $result = Result::ok(42);

        $this->assertTrue($result->isOk());
        $this->assertFalse($result->isErr());
    }

    public function testErrCreatesErrorResult(): void
    {
        $result = Result::err('error');

        $this->assertTrue($result->isErr());
        $this->assertFalse($result->isOk());
    }

    public function testOkWithNullValue(): void
    {
        $result = Result::ok(null);

        $this->assertTrue($result->isOk());
        $this->assertNull($result->unwrap());
    }

    public function testErrWithNullValue(): void
    {
        $result = Result::err(null);

        $this->assertTrue($result->isErr());
        $this->assertNull($result->unwrapErr());
    }

    public function testIsOkAndReturnsTrueWhenPredicateMatches(): void
    {
        $this->assertTrue(Result::ok(10)->isOkAnd(static fn(int $v) => $v > 5));
    }

    public function testIsOkAndReturnsFalseWhenPredicateFails(): void
    {
        $this->assertFalse(Result::ok(3)->isOkAnd(static fn(int $v) => $v > 5));
    }

    public function testIsOkAndReturnsFalseForErr(): void
    {
        $this->assertFalse(Result::err('error')->isOkAnd(static fn(mixed $v) => true));
    }

    public function testIsErrAndReturnsTrueWhenPredicateMatches(): void
    {
        $this->assertTrue(Result::err(404)->isErrAnd(static fn(int $code) => $code === 404));
    }

    public function testIsErrAndReturnsFalseWhenPredicateFails(): void
    {
        $this->assertFalse(Result::err(500)->isErrAnd(static fn(int $code) => $code === 404));
    }

    public function testIsErrAndReturnsFalseForOk(): void
    {
        $this->assertFalse(Result::ok(42)->isErrAnd(static fn(mixed $v) => true));
    }

    public function testUnwrapReturnsValueForOk(): void
    {
        $this->assertSame('value', Result::ok('value')->unwrap());
    }

    public function testUnwrapThrowsForErr(): void
    {
        $this->expectException(UnwrapError::class);
        $this->expectExceptionMessage('Cannot call unwrap() on an Err Result');

        Result::err('error')->unwrap();
    }

    public function testUnwrapErrReturnsErrorForErr(): void
    {
        $this->assertSame('error message', Result::err('error message')->unwrapErr());
    }

    public function testUnwrapErrThrowsForOk(): void
    {
        $this->expectException(UnwrapError::class);
        $this->expectExceptionMessage('Cannot call unwrapErr() on an Ok Result');

        Result::ok(42)->unwrapErr();
    }

    public function testUnwrapOrReturnsValueForOk(): void
    {
        $this->assertSame(42, Result::ok(42)->unwrapOr(0));
    }

    public function testUnwrapOrReturnsDefaultForErr(): void
    {
        $this->assertSame(0, Result::err('error')->unwrapOr(0));
    }

    public function testUnwrapOrElseReturnsValueForOk(): void
    {
        $this->assertSame(42, Result::ok(42)->unwrapOrElse(static fn() => 0));
    }

    public function testUnwrapOrElseCallsDefaultForErr(): void
    {
        $this->assertSame(99, Result::err('error')->unwrapOrElse(static fn() => 99));
    }

    public function testMapTransformsOkValue(): void
    {
        $mapped = Result::ok(5)->map(static fn(int $v) => $v * 2);

        $this->assertTrue($mapped->isOk());
        $this->assertSame(10, $mapped->unwrap());
    }

    public function testMapPreservesErrValue(): void
    {
        $mapped = Result::err('error')->map(static fn(int $v) => $v * 2);

        $this->assertTrue($mapped->isErr());
        $this->assertSame('error', $mapped->unwrapErr());
    }

    public function testMapChangesType(): void
    {
        $mapped = Result::ok(42)->map(static fn(int $v) => "value: {$v}");

        $this->assertSame('value: 42', $mapped->unwrap());
    }

    public function testMapErrTransformsErrValue(): void
    {
        $mapped = Result::err('not found')->mapErr(static fn(string $e) => \strtoupper($e));

        $this->assertTrue($mapped->isErr());
        $this->assertSame('NOT FOUND', $mapped->unwrapErr());
    }

    public function testMapErrPreservesOkValue(): void
    {
        $mapped = Result::ok(42)->mapErr(static fn(string $e) => \strtoupper($e));

        $this->assertTrue($mapped->isOk());
        $this->assertSame(42, $mapped->unwrap());
    }

    public function testMapErrChangesErrorType(): void
    {
        $mapped = Result::err('error')->mapErr(static fn(string $e) => \strlen($e));

        $this->assertSame(5, $mapped->unwrapErr());
    }

    public function testMapOrAppliesMapperForOk(): void
    {
        $this->assertSame(15, Result::ok(5)->mapOr(static fn(int $v) => $v * 3, 0));
    }

    public function testMapOrReturnsDefaultForErr(): void
    {
        $this->assertSame(0, Result::err('error')->mapOr(static fn(int $v) => $v * 3, 0));
    }

    public function testMapOrElseAppliesMapperForOk(): void
    {
        $value = Result::ok(5)->mapOrElse(
            static fn(int $v) => $v * 2,
            static fn(string $e) => -1,
        );

        $this->assertSame(10, $value);
    }

    public function testMapOrElseAppliesDefaultForErr(): void
    {
        $value = Result::err('missing')->mapOrElse(
            static fn(int $v) => $v * 2,
            static fn(string $e) => \strlen($e),
        );

        $this->assertSame(7, $value);
    }

    public function testMatchCallsOkBranchForOk(): void
    {
        $output = Result::ok(10)->match(
            static fn(int $v) => "ok:{$v}",
            static fn(mixed $e) => "err:{$e}",
        );

        $this->assertSame('ok:10', $output);
    }

    public function testMatchCallsErrBranchForErr(): void
    {
        $output = Result::err('failure')->match(
            static fn(mixed $v) => "ok:{$v}",
            static fn(string $e) => "err:{$e}",
        );

        $this->assertSame('err:failure', $output);
    }

    public function testMatchCanReturnDifferentTypes(): void
    {
        $toInt = [static fn(int $v) => $v, static fn(string $e) => 0];

        $this->assertSame(42, Result::ok(42)->match(...$toInt));
        $this->assertSame(0, Result::err('fail')->match(...$toInt));
    }

    public function testInspectCallsCallbackForOk(): void
    {
        $inspected = null;
        $returned = Result::ok(42)->inspect(static function(int $v) use (&$inspected): void {
            $inspected = $v;
        });

        $this->assertSame(42, $inspected);
        $this->assertTrue($returned->isOk());
        $this->assertSame(42, $returned->unwrap());
    }

    public function testInspectDoesNotCallCallbackForErr(): void
    {
        $called = false;
        $returned = Result::err('error')->inspect(static function(mixed $v) use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
        $this->assertTrue($returned->isErr());
        $this->assertSame('error', $returned->unwrapErr());
    }

    public function testInspectErrCallsCallbackForErr(): void
    {
        $inspected = null;
        $returned = Result::err('failure')->inspectErr(static function(string $e) use (&$inspected): void {
            $inspected = $e;
        });

        $this->assertSame('failure', $inspected);
        $this->assertTrue($returned->isErr());
        $this->assertSame('failure', $returned->unwrapErr());
    }

    public function testInspectErrDoesNotCallCallbackForOk(): void
    {
        $called = false;
        $returned = Result::ok(42)->inspectErr(static function(mixed $e) use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
        $this->assertTrue($returned->isOk());
        $this->assertSame(42, $returned->unwrap());
    }

    public function testOrReturnsOriginalForOk(): void
    {
        $result = Result::ok(1)->or(Result::ok(2));

        $this->assertSame(1, $result->unwrap());
    }

    public function testOrReturnsOtherForErr(): void
    {
        $result = Result::err('error')->or(Result::ok(2));

        $this->assertSame(2, $result->unwrap());
    }

    public function testOrReturnsBothErr(): void
    {
        $result = Result::err('first')->or(Result::err('second'));

        $this->assertTrue($result->isErr());
        $this->assertSame('second', $result->unwrapErr());
    }

    public function testOrElseReturnsOriginalForOk(): void
    {
        $output = Result::ok(1)->orElse(static fn(mixed $e) => Result::ok(99));

        $this->assertSame(1, $output->unwrap());
    }

    public function testOrElseCallsCallbackForErr(): void
    {
        $output = Result::err('error')->orElse(static fn(string $e) => Result::ok(\strlen($e)));

        $this->assertTrue($output->isOk());
        $this->assertSame(5, $output->unwrap());
    }

    public function testOrElseCanReturnErr(): void
    {
        $output = Result::err('first')->orElse(static fn(string $e) => Result::err('replaced'));

        $this->assertTrue($output->isErr());
        $this->assertSame('replaced', $output->unwrapErr());
    }

    public function testFlatMapAppliesCallbackForOk(): void
    {
        $output = Result::ok(5)->flatMap(static fn(int $v) => Result::ok($v * 2));

        $this->assertTrue($output->isOk());
        $this->assertSame(10, $output->unwrap());
    }

    public function testFlatMapShortCircuitsForErr(): void
    {
        $output = Result::err('error')->flatMap(static fn(int $v) => Result::ok($v * 2));

        $this->assertTrue($output->isErr());
        $this->assertSame('error', $output->unwrapErr());
    }

    public function testFlatMapCanProduceErr(): void
    {
        $output = Result::ok(-1)->flatMap(static function(int $v): Result {
            return $v >= 0 ? Result::ok($v) : Result::err('negative');
        });

        $this->assertTrue($output->isErr());
        $this->assertSame('negative', $output->unwrapErr());
    }

    public function testFlatMapChaining(): void
    {
        $output = Result::ok(2)
            ->flatMap(static fn(int $v) => Result::ok($v + 3))
            ->flatMap(static fn(int $v) => Result::ok($v * 10));

        $this->assertSame(50, $output->unwrap());
    }

    public function testFlatMapChainingStopsAtFirstErr(): void
    {
        $thirdCalled = false;

        $output = Result::ok(2)
            ->flatMap(static fn(int $v) => Result::err('stopped'))
            ->flatMap(static function(int $v) use (&$thirdCalled): Result {
                $thirdCalled = true;

                return Result::ok($v);
            });

        $this->assertTrue($output->isErr());
        $this->assertSame('stopped', $output->unwrapErr());
        $this->assertFalse($thirdCalled);
    }

    public function testOrElseChaining(): void
    {
        $output = Result::err('first')
            ->orElse(static fn(string $e) => Result::err('second'))
            ->orElse(static fn(string $e) => Result::ok(42));

        $this->assertTrue($output->isOk());
        $this->assertSame(42, $output->unwrap());
    }

    public function testOrElseChainingStopsAtFirstOk(): void
    {
        $thirdCalled = false;

        $output = Result::err('first')
            ->orElse(static fn(string $e) => Result::ok(10))
            ->orElse(static function(string $e) use (&$thirdCalled): Result {
                $thirdCalled = true;

                return Result::ok(20);
            });

        $this->assertSame(10, $output->unwrap());
        $this->assertFalse($thirdCalled);
    }

    public function testFlattenNestedOk(): void
    {
        $flat = Result::ok(Result::ok(42))->flatten();

        $this->assertTrue($flat->isOk());
        $this->assertSame(42, $flat->unwrap());
    }

    public function testFlattenNestedErr(): void
    {
        $flat = Result::ok(Result::err('inner error'))->flatten();

        $this->assertTrue($flat->isErr());
        $this->assertSame('inner error', $flat->unwrapErr());
    }

    public function testFlattenNonNestedOk(): void
    {
        $flat = Result::ok(42)->flatten();

        $this->assertTrue($flat->isOk());
        $this->assertSame(42, $flat->unwrap());
    }

    public function testFlattenOnErr(): void
    {
        $flat = Result::err('error')->flatten();

        $this->assertTrue($flat->isErr());
        $this->assertSame('error', $flat->unwrapErr());
    }

    public function testFlattenKeepsErrHoldingAResult(): void
    {
        $flat = Result::err(Result::ok(5))->flatten();

        $this->assertTrue($flat->isErr());
        $this->assertTrue($flat->unwrapErr()->isOk());
    }

    public function testFlattenOnlyOneLevel(): void
    {
        $flat = Result::ok(Result::ok(Result::ok(42)))->flatten();

        $this->assertTrue($flat->isOk());
        $inner = $flat->unwrap();
        $this->assertInstanceOf(Result::class, $inner);
        $this->assertSame(42, $inner->unwrap());
    }

    public function testFlattenNestedErrInErr(): void
    {
        $flat = Result::err(Result::err('deep'))->flatten();

        $this->assertTrue($flat->isErr());
        $this->assertSame('deep', $flat->unwrapErr());
    }

    public function testOptionReturnsSomeForOk(): void
    {
        $option = Result::ok(42)->toOption();

        $this->assertInstanceOf(Option::class, $option);
        $this->assertTrue($option->isSome());
        $this->assertSame(42, $option->unwrap());
    }

    public function testOptionReturnsNoneForErr(): void
    {
        $option = Result::err('error')->toOption();

        $this->assertInstanceOf(Option::class, $option);
        $this->assertTrue($option->isNone());
    }

    public function testMapThenUnwrapOr(): void
    {
        $ok = Result::ok(5)
            ->map(static fn(int $v) => $v * 2)
            ->unwrapOr(0);
        $err = Result::err('fail')
            ->map(static fn(int $v) => $v * 2)
            ->unwrapOr(0);

        $this->assertSame(10, $ok);
        $this->assertSame(0, $err);
    }

    public function testFlatMapWithOption(): void
    {
        $option = Result::ok(10)
            ->flatMap(static fn(int $v) => Result::ok($v + 5))
            ->toOption();

        $this->assertTrue($option->isSome());
        $this->assertSame(15, $option->unwrap());
    }

    public function testErrFlatMapToOption(): void
    {
        $option = Result::err('fail')
            ->flatMap(static fn(int $v) => Result::ok($v + 5))
            ->toOption();

        $this->assertTrue($option->isNone());
    }

    public function testInspectDoesNotAlterResult(): void
    {
        $log = [];

        $result = Result::ok(42)
            ->inspect(static function(int $v) use (&$log): void {
                $log[] = "ok:{$v}";
            })
            ->map(static fn(int $v) => $v + 1)
            ->inspect(static function(int $v) use (&$log): void {
                $log[] = "mapped:{$v}";
            });

        $this->assertSame(43, $result->unwrap());
        $this->assertSame(['ok:42', 'mapped:43'], $log);
    }

    public function testInspectErrDoesNotAlterResult(): void
    {
        $log = [];

        $result = Result::err('oops')
            ->inspectErr(static function(string $e) use (&$log): void {
                $log[] = "err:{$e}";
            })
            ->mapErr(static fn(string $e) => \strtoupper($e))
            ->inspectErr(static function(string $e) use (&$log): void {
                $log[] = "mapped:{$e}";
            });

        $this->assertSame('OOPS', $result->unwrapErr());
        $this->assertSame(['err:oops', 'mapped:OOPS'], $log);
    }

    public function testComplexMonadicChain(): void
    {
        $parse = static fn(string $s): Result => match (true) {
            \is_numeric($s) => Result::ok((int) $s),
            default => Result::err("not a number: {$s}"),
        };

        $double = static fn(int $v): Result => Result::ok($v * 2);

        $validate = static fn(int $v): Result => match (true) {
            $v <= 100 => Result::ok($v),
            default => Result::err("too large: {$v}"),
        };

        $success = $parse('25')->flatMap($double)->flatMap($validate);
        $this->assertTrue($success->isOk());
        $this->assertSame(50, $success->unwrap());

        $parseFail = $parse('not_a_number')->flatMap($double)->flatMap($validate);
        $this->assertTrue($parseFail->isErr());
        $this->assertSame('not a number: not_a_number', $parseFail->unwrapErr());

        $tooLarge = $parse('80')->flatMap($double)->flatMap($validate);
        $this->assertTrue($tooLarge->isErr());
        $this->assertSame('too large: 160', $tooLarge->unwrapErr());
    }

    public function testOrElseRecovery(): void
    {
        $result = Result::err('primary failed')
            ->orElse(static fn(string $e): Result => Result::ok(0))
            ->flatMap(static fn(int $v) => Result::ok($v + 100));

        $this->assertTrue($result->isOk());
        $this->assertSame(100, $result->unwrap());
    }

    public function testMatchWithSideEffects(): void
    {
        $log = [];
        $okBranch = static function(int $v) use (&$log): void { $log[] = "success:{$v}"; };
        $errBranch = static function(string $e) use (&$log): void { $log[] = "error:{$e}"; };

        Result::ok(42)->match($okBranch, $errBranch);
        Result::err('fail')->match($okBranch, $errBranch);

        $this->assertSame(['success:42', 'error:fail'], $log);
    }

    public function testFromWithSuccessfulCallableReturnsOk(): void
    {
        $result = Result::from(static fn(): int => 42);

        $this->assertTrue($result->isOk());
        $this->assertSame(42, $result->unwrap());
    }

    public function testFromWithThrowingCallableReturnsErr(): void
    {
        $exception = new \RuntimeException('boom');
        $result = Result::from(static function() use ($exception): never {
            throw $exception;
        });

        $this->assertTrue($result->isErr());
        $this->assertSame($exception, $result->unwrapErr());
    }

    public function testFromCatchesError(): void
    {
        $result = Result::from(static function(): never {
            throw new \Error('type error');
        });

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(\Error::class, $result->unwrapErr());
        $this->assertSame('type error', $result->unwrapErr()->getMessage());
    }

    public function testFromWithNullReturnReturnsOk(): void
    {
        $result = Result::from(static fn(): null => null);

        $this->assertTrue($result->isOk());
        $this->assertNull($result->unwrap());
    }
}
